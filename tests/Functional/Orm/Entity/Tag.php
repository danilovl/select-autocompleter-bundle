<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Entity;

use Doctrine\Common\Collections\{
    Collection,
    ArrayCollection
};
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'tag')]
#[ORM\Entity]
class Tag
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public ?int $id = null;

    /**
     * @var Collection<int, City>
     */
    #[ORM\ManyToMany(targetEntity: City::class, mappedBy: 'tags')]
    public Collection $cities;

    public function __construct(
        #[ORM\Column(type: Types::STRING)]
        public string $name
    ) {
        $this->cities = new ArrayCollection;
    }
}
