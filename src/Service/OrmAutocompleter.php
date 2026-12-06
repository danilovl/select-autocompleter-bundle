<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Service;

use Danilovl\SelectAutocompleterBundle\Model\Paginator\PaginatorBuilderObject;
use Doctrine\DBAL\ArrayParameterType;
use Danilovl\SelectAutocompleterBundle\Constant\{
    SearchConstant,
    OrderByConstant
};
use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Tool\Paginator\Interfaces\PaginatorInterface;
use Danilovl\SelectAutocompleterBundle\Tool\Paginator\Paginator;
use Doctrine\ORM\QueryBuilder;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\ChoiceList\{
    EntityLoaderInterface,
    ORMQueryBuilderLoader
};

class OrmAutocompleter extends BaseDoctrineAutocompleter
{
    protected const string LIKE_ESCAPE_CHAR = '!';

    /**
     * @param string[] $identifiers
     */
    public function reverseTransform(array $identifiers): array
    {
        $identifiers = array_map('intval', $identifiers);

        return $this->createReverseTransformQueryBuilder($identifiers)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param int[] $identifiers
     */
    protected function createReverseTransformQueryBuilder(array $identifiers): QueryBuilder
    {
        $queryBuilder = $this->createAutocompleterQueryBuilder(new AutocompleterQuery);
        $alias = $queryBuilder->getRootAliases()[0];
        $idProperty = $this->config->idProperty;

        return $queryBuilder
            ->andWhere("$alias.$idProperty IN (:autocompleter_ids)")
            ->setParameter('autocompleter_ids', $identifiers)
            ->setFirstResult(0)
            ->setMaxResults(null);
    }

    protected function createQueryBuilder(): QueryBuilder
    {
        $builder = $this->getManager()
            ->getRepository($this->config->class)
            ->createQueryBuilder($this->config->rootAlias);

        $this->addingWhere($builder);
        $this->excludedEntityId($builder);

        return $builder;
    }

    protected function createAutocompleterQueryBuilder(AutocompleterQuery $query): QueryBuilder
    {
        $builder = $this->createQueryBuilderByRepository($query);
        if ($builder !== null) {
            return $builder;
        }

        $builder = $this->createQueryBuilder();
        $this->addingSearchCondition($builder, $query);
        $this->addingDependentSelectCondition($builder, $query);
        $this->addingOrderBy($builder);

        $builder->setFirstResult($this->getOffset($query));
        $builder->setMaxResults($this->config->limit);

        return $builder;
    }

    protected function addingWhere(QueryBuilder $builder): void
    {
        foreach ($this->config->where as $where) {
            $builder->andWhere($where);
        }
    }

    protected function addingSearchCondition(QueryBuilder $builder, AutocompleterQuery $query): void
    {
        if (empty($query->search)) {
            return;
        }

        $alias = $this->config->rootAlias;
        $or = $builder->expr()->orX();
        $escapeChar = self::LIKE_ESCAPE_CHAR;
        $search = $this->escapeLike($query->search);

        if (empty($this->config->searchPattern)) {
            foreach ($this->config->searchSimple as $field => $searchType) {
                if ($searchType === SearchConstant::EQUAL) {
                    $or->add("{$alias}.{$field} = :autocompleter_{$field}");
                    $builder->setParameter("autocompleter_{$field}", $query->search);
                } else {
                    $end = in_array($searchType, [SearchConstant::START, SearchConstant::ANY]) ? '%' : '';
                    $start = in_array($searchType, [SearchConstant::END, SearchConstant::ANY]) ? '%' : '';

                    $or->add("{$alias}.{$field} LIKE :autocompleter_{$field} ESCAPE '{$escapeChar}'");
                    $builder->setParameter("autocompleter_{$field}", $start . $search . $end);
                }
            }
        }

        foreach ($this->config->searchPattern as $field => $pattern) {
            $or->add("{$alias}.{$field} LIKE :autocompleter_{$field} ESCAPE '{$escapeChar}'");
            $builder->setParameter("autocompleter_{$field}", str_replace('$search', $search, $pattern));
        }

        $builder->andWhere($or);
    }

    /**
     * Makes LIKE wildcards in user input literal, so "%" or "_" do not match everything.
     */
    protected function escapeLike(string $search): string
    {
        $escapeChar = self::LIKE_ESCAPE_CHAR;

        return str_replace(
            [$escapeChar, '%', '_'],
            [$escapeChar . $escapeChar, $escapeChar . '%', $escapeChar . '_'],
            $search
        );
    }

    protected function addingOrderBy(QueryBuilder $builder): void
    {
        $alias = $this->config->rootAlias;
        if (empty($this->config->orderBy)) {
            $sort = sprintf('%s.%s', $alias, $this->config->idProperty);
            $builder->addOrderBy($sort, SortDirection::Ascending);

            return;
        }

        foreach ($this->config->orderBy as $sort => $order) {
            $direction = $order === OrderByConstant::DESC ? SortDirection::Descending : SortDirection::Ascending;
            $builder->addOrderBy("{$alias}.$sort", $direction);
        }
    }

    protected function excludedEntityId(QueryBuilder $builder): void
    {
        $excludedEntityId = $this->config->excludedEntityId;
        if (empty($excludedEntityId)) {
            return;
        }

        $field = sprintf('%s.%s', $this->config->rootAlias, $this->config->idProperty);

        $builder->andWhere($builder->expr()->notIn($field, ':autocompleter_excluded_id'));
        $builder->setParameter('autocompleter_excluded_id', $excludedEntityId, ArrayParameterType::INTEGER);
    }

    protected function addingDependentSelectCondition(
        QueryBuilder $builder,
        AutocompleterQuery $query
    ): void {
        $dependentIds = $query->dependentId;
        $dependentSelectItems = $this->config->dependentSelects;

        if (empty($dependentIds) || empty($dependentSelectItems)) {
            return;
        }

        foreach ($dependentIds as $name => $ids) {
            $dependentSelect = null;
            foreach ($dependentSelectItems as $dependentSelectItem) {
                if ($name === $dependentSelectItem->name) {
                    $dependentSelect = $dependentSelectItem;

                    break;
                }
            }

            if ($dependentSelect === null) {
                continue;
            }

            $ids = $this->normalizeDependentIds($ids);

            if (empty($ids)) {
                continue;
            }

            $property = sprintf('%s.%s', $this->config->rootAlias, $dependentSelect->parentProperty);

            if (!empty($dependentSelect->manyToMany)) {
                $lastAlias = null;

                foreach ($dependentSelect->manyToMany as $alias => $join) {
                    $builder->join($join, $alias);
                    $lastAlias = $alias;
                }

                $property = sprintf('%s.%s', $lastAlias, $dependentSelect->parentProperty);
            }

            $parameterName = sprintf('autocompleter_dependent_%s', $name);

            $builder->andWhere($builder->expr()->in($property, ":$parameterName"));
            $builder->setParameter($parameterName, $ids, ArrayParameterType::INTEGER);
        }
    }

    protected function createPaginator(): PaginatorInterface
    {
        return new Paginator($this->getPaginatorBuilder());
    }

    protected function getPaginatorBuilder(): PaginatorBuilderObject
    {
        $paginatorBuilder = new PaginatorBuilderObject;
        $paginatorBuilder->originQueryBuilder = $this->createQueryBuilder();
        $paginatorBuilder->autocompleterQueryBuilder = $this->createAutocompleterQueryBuilder($this->autocompleterQuery);

        return $paginatorBuilder;
    }

    protected function getLoader(): EntityLoaderInterface
    {
        return new ORMQueryBuilderLoader($this->createQueryBuilder());
    }
}
