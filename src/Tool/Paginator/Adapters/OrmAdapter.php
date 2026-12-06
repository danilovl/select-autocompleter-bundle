<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tool\Paginator\Adapters;

use Danilovl\SelectAutocompleterBundle\Model\Paginator\PaginatorBuilderObject;
use Danilovl\SelectAutocompleterBundle\Tool\Paginator\Interfaces\PaginatorAdapterInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\{
    OffsetPaginator,
    Window
};

class OrmAdapter implements PaginatorAdapterInterface
{
    private Query $query;

    private OffsetPaginator $ormPaginator;

    public function __construct(PaginatorBuilderObject $paginatorBuilderObject)
    {
        $this->query = $paginatorBuilderObject->autocompleterQueryBuilder->getQuery();

        foreach ($paginatorBuilderObject->hits as $name => $value) {
            $this->query->setHint($name, $value);
        }

        $this->ormPaginator = new OffsetPaginator;
    }

    public function getTotalCount(): int
    {
        return $this->ormPaginator->getTotalCount($this->query);
    }

    public function getResult(): array
    {
        $firstResult = $this->query->getFirstResult();
        $maxResults = $this->query->getMaxResults();

        if ($maxResults === null || $maxResults < 1) {
            /** @var array $result */
            $result = $this->query->getResult();

            return $result;
        }

        $window = new Window(max(0, $firstResult), $maxResults);
        $page = $this->ormPaginator->paginate($this->query, $window);

        return array_values($page->getItems());
    }
}
