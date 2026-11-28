<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm\Document;

use Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm\Repository\CityRepository;
use Doctrine\ODM\MongoDB\Mapping\Annotations as ODM;

#[ODM\Document(collection: 'city', repositoryClass: CityRepository::class)]
class City
{
    #[ODM\Id]
    public ?string $id = null;

    public function __construct(
        #[ODM\Field(type: 'string')]
        public string $name,
        #[ODM\ReferenceOne(storeAs: 'id', targetDocument: Country::class)]
        public Country $country,
        #[ODM\Field(type: 'int')]
        public int $population,
        #[ODM\Field(type: 'string')]
        public string $code,
        #[ODM\Field(type: 'bool')]
        public bool $active = true,
        #[ODM\Field(type: 'string', nullable: true)]
        public ?string $image = null
    ) {}

    public function __toString(): string
    {
        return "$this->name ($this->code)";
    }
}
