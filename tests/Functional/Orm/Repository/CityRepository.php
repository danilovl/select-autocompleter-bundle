<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Repository;

use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Model\Config\Config;
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Entity\City;
use Doctrine\ORM\{
    QueryBuilder,
    EntityRepository
};
use SortDirection;

/**
 * @extends EntityRepository<City>
 */
class CityRepository extends EntityRepository
{
    public function searchBigCities(AutocompleterQuery $query, Config $config): QueryBuilder
    {
        $alias = $config->rootAlias;
        $search = '%' . $query->search . '%';

        return $this->createQueryBuilder($alias)
            ->andWhere("$alias.population >= :population")
            ->andWhere("$alias.name LIKE :search")
            ->setParameter('population', 1_000_000)
            ->setParameter('search', $search)
            ->orderBy("$alias.name", SortDirection::Ascending)
            ->setFirstResult(($query->page - 1) * $config->limit)
            ->setMaxResults($config->limit);
    }
}
