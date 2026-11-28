<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Entity;

use Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Repository\CityRepository;
use Doctrine\Common\Collections\{
    Collection,
    ArrayCollection
};
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'city')]
#[ORM\Entity(repositoryClass: CityRepository::class)]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public ?int $id = null;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy: 'cities')]
    #[ORM\JoinTable(name: 'city_tag')]
    public Collection $tags;

    public function __construct(
        #[ORM\Column(type: Types::STRING)]
        public string $name,
        #[ORM\ManyToOne(targetEntity: Country::class)]
        #[ORM\JoinColumn(name: 'id_country', referencedColumnName: 'id', nullable: false)]
        public Country $country,
        #[ORM\Column(type: Types::INTEGER)]
        public int $population,
        #[ORM\Column(type: Types::STRING, length: 3)]
        public string $code,
        #[ORM\Column(type: Types::BOOLEAN)]
        public bool $active = true,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        public ?string $image = null
    ) {
        $this->tags = new ArrayCollection;
    }

    public function __toString(): string
    {
        return "$this->name ($this->code)";
    }

    public function addTag(Tag $tag): void
    {
        $this->tags->add($tag);
        $tag->cities->add($this);
    }
}
