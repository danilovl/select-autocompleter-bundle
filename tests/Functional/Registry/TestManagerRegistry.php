<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Registry;

use Doctrine\Persistence\{
    ObjectManager,
    AbstractManagerRegistry
};

class TestManagerRegistry extends AbstractManagerRegistry
{
    public function __construct(private readonly ObjectManager $manager)
    {
        parent::__construct(
            'test',
            ['default' => 'default'],
            ['default' => 'default'],
            'default',
            'default',
            ObjectManager::class
        );
    }

    protected function getService(string $name): object
    {
        return $this->manager;
    }

    protected function resetService(string $name): void {}
}
