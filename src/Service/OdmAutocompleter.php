<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Service;

use Danilovl\SelectAutocompleterBundle\Model\Paginator\PaginatorBuilderObject;
use Danilovl\SelectAutocompleterBundle\Constant\{
    SearchConstant,
    OrderByConstant
};
use Danilovl\SelectAutocompleterBundle\Exception\RuntimeException;
use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Tool\Paginator\Interfaces\PaginatorInterface;
use Danilovl\SelectAutocompleterBundle\Tool\Paginator\Paginator;
use Symfony\Bridge\Doctrine\Form\ChoiceList\EntityLoaderInterface;
use Doctrine\Bundle\MongoDBBundle\Form\ChoiceList\MongoDBQueryBuilderLoader;
use Doctrine\ODM\MongoDB\Query\Builder;
use MongoDB\BSON\{
    Regex,
    Document
};
use Throwable;

class OdmAutocompleter extends BaseDoctrineAutocompleter
{
    protected function createBuilder(): Builder
    {
        $builder = $this->getManager()
            ->getRepository($this->config->class)
            ->createQueryBuilder();

        $this->addingWhere($builder);
        $this->excludedEntityId($builder);

        return $builder;
    }

    protected function createAutocompleterBuilder(AutocompleterQuery $query): Builder
    {
        $builder = $this->createQueryBuilderByRepository($query);
        if ($builder !== null) {
            return $builder;
        }

        $builder = $this->createBuilder();
        $this->addingSearchCondition($builder, $query);
        $this->addingDependentSelectCondition($builder, $query);
        $this->addingSort($builder);

        $builder->skip($this->getOffset($query));
        $builder->limit($this->config->limit);

        return $builder;
    }

    protected function addingDependentSelectCondition(
        Builder $builder,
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

            $builder->field($dependentSelect->parentProperty)->in($ids);
        }
    }

    protected function addingSearchCondition(Builder $builder, AutocompleterQuery $query): void
    {
        if (empty($query->search)) {
            return;
        }

        $or = $builder->expr();

        if (empty($this->config->searchPattern)) {
            foreach ($this->config->searchSimple as $field => $searchType) {
                $pattern = $this->createSearchSimplePattern($query->search, $searchType);
                $or->addOr($builder->expr()->field($field)->equals(new Regex($pattern, 'i')));
            }
        }

        foreach ($this->config->searchPattern as $field => $pattern) {
            $searchTerm = $this->createSearchPattern($query->search, $pattern);
            $or->addOr($builder->expr()->field($field)->equals(new Regex($searchTerm, 'i')));
        }

        $builder->addAnd($or);
    }

    protected function createSearchSimplePattern(string $search, string $searchType): string
    {
        $start = in_array($searchType, [SearchConstant::START, SearchConstant::EQUAL], true) ? '^' : '';
        $end = in_array($searchType, [SearchConstant::END, SearchConstant::EQUAL], true) ? '$' : '';

        return sprintf('%s%s%s', $start, preg_quote($search), $end);
    }

    protected function createSearchPattern(string $search, string $pattern): string
    {
        return str_replace('$search', preg_quote($search), $pattern);
    }

    protected function addingSort(Builder $builder): void
    {
        if (empty($this->config->orderBy)) {
            $builder->sort($this->config->property, OrderByConstant::ASC);

            return;
        }

        foreach ($this->config->orderBy as $sort => $order) {
            $builder->sort($sort, $order);
        }
    }

    /**
     * Each "where" item is a MongoDB query document written as (extended) JSON,
     * for example '{"active": true}' or '{"createdAt": {"$gte": {"$date": "2020-01-01T00:00:00Z"}}}'.
     */
    protected function addingWhere(Builder $builder): void
    {
        foreach ($this->config->where as $where) {
            $builder->addAnd($this->parseWhere($where));
        }
    }

    protected function parseWhere(mixed $where): array
    {
        if (is_array($where)) {
            return $where;
        }

        if (!is_string($where)) {
            throw new RuntimeException(sprintf('ODM "where" condition must be a JSON string, "%s" given.', get_debug_type($where)));
        }

        try {
            /** @var array $condition */
            $condition = Document::fromJSON($where)->toPHP([
                'root' => 'array',
                'document' => 'array',
                'array' => 'array'
            ]);
        } catch (Throwable $exception) {
            throw new RuntimeException(sprintf('ODM "where" condition "%s" is not a valid JSON query document.', $where), 0, $exception);
        }

        return $condition;
    }

    protected function excludedEntityId(Builder $builder): void
    {
        $excludedEntityId = $this->config->excludedEntityId;
        if (!empty($excludedEntityId)) {
            $builder->field($this->config->idProperty)->notIn($excludedEntityId);
        }
    }

    protected function createPaginator(): PaginatorInterface
    {
        return new Paginator($this->getPaginatorBuilder());
    }

    protected function getPaginatorBuilder(): PaginatorBuilderObject
    {
        $paginatorBuilder = new PaginatorBuilderObject;
        $paginatorBuilder->originQueryBuilder = $this->createBuilder();
        $paginatorBuilder->autocompleterQueryBuilder = $this->createAutocompleterBuilder($this->autocompleterQuery);

        return $paginatorBuilder;
    }

    protected function getLoader(): EntityLoaderInterface
    {
        return new MongoDBQueryBuilderLoader($this->createBuilder());
    }
}
