<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm;

use Danilovl\SelectAutocompleterBundle\Exception\RuntimeException;
use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Service\{
    OdmAutocompleter,
    BaseDoctrineAutocompleter
};
use Danilovl\SelectAutocompleterBundle\Tests\Functional\AbstractAutocompleterFunctionalTestCase;
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Odm\Document\{
    City,
    Country
};
use Danilovl\SelectAutocompleterBundle\Tests\Functional\Registry\TestManagerRegistry;
use Doctrine\ODM\MongoDB\{
    Configuration,
    DocumentManager
};
use Doctrine\ODM\MongoDB\Mapping\Driver\AttributeDriver;
use MongoDB\BSON\ObjectId;
use MongoDB\Client;
use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class OdmAutocompleterFunctionalTest extends AbstractAutocompleterFunctionalTestCase
{
    private static ?DocumentManager $documentManager = null;

    /**
     * @var array<string, string>
     */
    private static array $cityIds = [];

    /**
     * @var array<string, string>
     */
    private static array $countryIds = [];

    public static function setUpBeforeClass(): void
    {
        $url = self::env('MONGODB_URL');
        if ($url === null) {
            return;
        }

        $config = new Configuration;
        $config->setDefaultDB(self::env('MONGODB_DB') ?? 'select_autocompleter_test');
        $config->setMetadataDriverImpl(new AttributeDriver([__DIR__ . '/Document']));
        $config->setUseNativeLazyObject(true);
        $hydratorDir = sys_get_temp_dir() . '/select-autocompleter-odm/hydrators';
        $config->setHydratorDir($hydratorDir);
        $config->setHydratorNamespace('Hydrators');
        $persistentCollectionDir = sys_get_temp_dir() . '/select-autocompleter-odm/collections';
        $config->setPersistentCollectionDir($persistentCollectionDir);
        $config->setPersistentCollectionNamespace('PersistentCollections');

        $documentManager = DocumentManager::create(new Client($url), $config);
        $documentManager->getSchemaManager()->dropDocumentCollection(City::class);
        $documentManager->getSchemaManager()->dropDocumentCollection(Country::class);

        self::loadFixtures($documentManager);
        $documentManager->clear();

        self::$documentManager = $documentManager;
    }

    public static function tearDownAfterClass(): void
    {
        self::$documentManager = null;
    }

    protected function setUp(): void
    {
        if (self::$documentManager === null) {
            $this->markTestSkipped('Environment variable MONGODB_URL is not set.');
        }

        self::$documentManager->clear();
    }

    public function testDefaultOrderIsByProperty(): void
    {
        $result = $this->autocomplete(['order_by' => [], 'limit' => 3], new AutocompleterQuery);

        $this->assertSame(['Berlin', 'Bonn', 'Bordeaux'], $this->texts($result));
    }

    public function testWhereMultipleConditions(): void
    {
        $result = $this->autocomplete(
            ['where' => ['{"active": true}', '{"population": {"$gte": 1000000}}']],
            new AutocompleterQuery
        );

        $this->assertSame(['Berlin', 'Munich', 'Paris', 'Prague'], $this->texts($result));
    }

    public function testWhereInvalidJson(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not a valid JSON query document');

        $this->autocomplete(['where' => ['active = true']], new AutocompleterQuery);
    }

    public function testWhereExtendedJson(): void
    {
        $where = sprintf('{"_id": {"$oid": "%s"}}', $this->cityId('Lyon'));

        $result = $this->autocomplete(['where' => [$where]], new AutocompleterQuery);

        $this->assertSame(['Lyon'], $this->texts($result));
    }

    protected function createAutocompleter(): BaseDoctrineAutocompleter
    {
        /** @var DocumentManager $documentManager */
        $documentManager = self::$documentManager;

        return new OdmAutocompleter(new TestManagerRegistry($documentManager), $this->createConfigResolver());
    }

    protected function cityClass(): string
    {
        return City::class;
    }

    protected function cityId(string $name): string
    {
        return self::$cityIds[$name];
    }

    protected function countryId(string $name): string
    {
        return self::$countryIds[$name];
    }

    protected function notExistId(): string
    {
        return (string) new ObjectId;
    }

    protected function whereActive(): string
    {
        return '{"active": true}';
    }

    protected function searchPatternStartsWith(): string
    {
        return '^$search';
    }

    private static function loadFixtures(DocumentManager $documentManager): void
    {
        $countries = [];
        foreach (self::COUNTRIES as $name) {
            $countries[$name] = new Country($name);
            $documentManager->persist($countries[$name]);
        }

        $cities = [];
        foreach (self::CITIES as $name => [$country, $population, $active, , $code]) {
            $image = self::IMAGES[$name] ?? null;
            $cities[$name] = new City($name, $countries[$country], $population, $code, $active, $image);
            $documentManager->persist($cities[$name]);
        }

        $documentManager->flush();

        self::$countryIds = array_map(static fn (Country $country): string => (string) $country->id, $countries);
        self::$cityIds = array_map(static fn (City $city): string => (string) $city->id, $cities);
    }
}
