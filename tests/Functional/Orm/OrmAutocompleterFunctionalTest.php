<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm;

use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Service\{
    OrmAutocompleter,
    BaseDoctrineAutocompleter
};
use Danilovl\SelectAutocompleterBundle\Tests\Functional\AbstractAutocompleterFunctionalTestCase;
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Orm\Entity\{
    Tag,
    City,
    Country
};
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Registry\TestManagerRegistry;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\{
    ORMSetup,
    EntityManager
};
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class OrmAutocompleterFunctionalTest extends AbstractAutocompleterFunctionalTestCase
{
    private static ?EntityManager $entityManager = null;

    /**
     * @var array<string, int>
     */
    private static array $cityIds = [];

    /**
     * @var array<string, int>
     */
    private static array $countryIds = [];

    public static function setUpBeforeClass(): void
    {
        $url = self::env('DATABASE_URL');
        if ($url === null) {
            return;
        }

        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/Entity'], true);
        $config->enableNativeLazyObjects(true);

        $connectionParams = new DsnParser(['mysql' => 'pdo_mysql'])->parse($url);
        $connection = DriverManager::getConnection($connectionParams, $config);

        $entityManager = new EntityManager($connection, $config);

        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        self::loadFixtures($entityManager);
        $entityManager->clear();

        self::$entityManager = $entityManager;
    }

    public static function tearDownAfterClass(): void
    {
        self::$entityManager?->getConnection()->close();
        self::$entityManager = null;
    }

    protected function setUp(): void
    {
        if (self::$entityManager === null) {
            $this->markTestSkipped('Environment variable DATABASE_URL is not set.');
        }

        self::$entityManager->clear();
    }

    public function testDefaultOrderIsById(): void
    {
        $result = $this->autocomplete(['order_by' => [], 'limit' => 3], new AutocompleterQuery);

        $this->assertSame(['Prague', 'Brno', 'Ostrava'], $this->texts($result));
    }

    public function testDependentSelectManyToMany(): void
    {
        $autocompleterQuery = new AutocompleterQuery('', 1, ['city' => [(string) $this->cityId('Prague')]]);
        $options = [
            'class' => Tag::class,
            'dependent_selects' => [
                [
                    'name' => 'city',
                    'parent_property' => 'id',
                    'many_to_many' => ['city' => 'e.cities']
                ]
            ]
        ];
        $result = $this->createConfiguredAutocompleter($options)->autocomplete($autocompleterQuery);

        $this->assertSame(['capital', 'university'], $this->texts($result));
    }

    public function testManyToManyParentsPaginated(): void
    {
        $options = [
            'class' => Tag::class,
            'limit' => 1,
            'dependent_selects' => [
                [
                    'name' => 'city',
                    'parent_property' => 'id',
                    'many_to_many' => ['city' => 'e.cities']
                ]
            ]
        ];
        $autocompleter = $this->createConfiguredAutocompleter($options);

        $query = ['city' => [(string) $this->cityId('Prague'), (string) $this->cityId('Berlin')]];
        $autocompleterQuery = new AutocompleterQuery('', 1, $query);
        $first = $autocompleter->autocomplete($autocompleterQuery);
        $autocompleterQuery = new AutocompleterQuery('', 2, $query);
        $second = $autocompleter->autocomplete($autocompleterQuery);

        $this->assertSame(['capital'], $this->texts($first));
        $this->assertTrue($this->more($first));
        $this->assertSame(['university'], $this->texts($second));
        $this->assertFalse($this->more($second));
    }

    protected function createAutocompleter(): BaseDoctrineAutocompleter
    {
        /** @var EntityManager $entityManager */
        $entityManager = self::$entityManager;

        return new OrmAutocompleter(new TestManagerRegistry($entityManager), $this->createConfigResolver());
    }

    protected function cityClass(): string
    {
        return City::class;
    }

    protected function cityId(string $name): int
    {
        return self::$cityIds[$name];
    }

    protected function countryId(string $name): int
    {
        return self::$countryIds[$name];
    }

    protected function notExistId(): string
    {
        return '999999';
    }

    protected function whereActive(): string
    {
        return 'e.active = true';
    }

    protected function searchPatternStartsWith(): string
    {
        return '$search%';
    }

    private static function loadFixtures(EntityManager $entityManager): void
    {
        $countries = [];
        foreach (self::COUNTRIES as $name) {
            $countries[$name] = new Country($name);
            $entityManager->persist($countries[$name]);
        }

        $tags = [];
        $cities = [];
        foreach (self::CITIES as $name => [$country, $population, $active, $tagNames, $code]) {
            $image = self::IMAGES[$name] ?? null;
            $city = new City($name, $countries[$country], $population, $code, $active, $image);

            foreach ($tagNames as $tagName) {
                $tags[$tagName] ??= new Tag($tagName);
                $entityManager->persist($tags[$tagName]);
                $city->addTag($tags[$tagName]);
            }

            $entityManager->persist($city);
            $cities[$name] = $city;
        }

        $entityManager->flush();

        self::$countryIds = array_map(static fn (Country $country): int => (int) $country->id, $countries);
        self::$cityIds = array_map(static fn (City $city): int => (int) $city->id, $cities);
    }
}
