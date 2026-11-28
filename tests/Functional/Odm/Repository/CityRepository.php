<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm\Repository;

use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Model\Config\Config;
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm\Document\City;
use Doctrine\ODM\MongoDB\Query\Builder;
use Doctrine\ODM\MongoDB\Repository\DocumentRepository;
use MongoDB\BSON\Regex;

/**
 * @extends DocumentRepository<City>
 */
class CityRepository extends DocumentRepository
{
    public function searchBigCities(AutocompleterQuery $query, Config $config): Builder
    {
        $regex = new Regex(preg_quote($query->search), 'i');

        return $this->createQueryBuilder()
            ->field('population')->gte(1_000_000)
            ->field('name')->equals($regex)
            ->sort('name', 'ASC')
            ->skip(($query->page - 1) * $config->limit)
            ->limit($config->limit);
    }
}
