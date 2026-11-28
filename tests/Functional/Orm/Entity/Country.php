<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'country')]
#[ORM\Entity]
class Country
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::STRING)]
        public string $name
    ) {}
}
