<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Functional;

use Danilovl\SelectAutocompleterBundle\Form\DataTransformer\AutocompleterTransformer;
use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Model\SelectDataFormat\{
    Item,
    Result
};
use Danilovl\SelectAutocompleterBundle\Resolver\Config\{
    CdnResolver,
    RouteResolver,
    SecurityResolver,
    ToStringResolver,
    RepositoryResolver,
    SelectOptionResolver,
    DependentSelectsResolver,
    AutocompleterConfigResolver
};
use Danilovl\SelectAutocompleterBundle\Controller\AutocompleterController;
use Danilovl\SelectAutocompleterBundle\Service\{
    AutocompleterService,
    AutocompleterContainer,
    BaseDoctrineAutocompleter
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

abstract class AbstractAutocompleterFunctionalTestCase extends TestCase
{
    /**
     * name => [country, population, active, tags, code]
     */
    protected const array CITIES = [
        'Prague' => ['Czechia', 1_300_000, true, ['capital', 'university'], 'PRG'],
        'Brno' => ['Czechia', 380_000, true, ['university'], 'BRQ'],
        'Ostrava' => ['Czechia', 280_000, true, [], 'OSR'],
        'Plzen' => ['Czechia', 170_000, false, [], 'PLZ'],
        'Berlin' => ['Germany', 3_600_000, true, ['capital'], 'BER'],
        'Bremen' => ['Germany', 560_000, true, ['port'], 'BRE'],
        'Bonn' => ['Germany', 330_000, true, ['university'], 'BNJ'],
        'Munich' => ['Germany', 1_500_000, true, [], 'MUC'],
        'Paris' => ['France', 2_100_000, true, ['capital'], 'PAR'],
        'Lyon' => ['France', 520_000, true, ['university'], 'LYS'],
        'Bordeaux' => ['France', 260_000, false, ['port'], 'BOD'],
    ];

    protected const array IMAGES = ['Prague' => '/images/prague.png'];

    protected const array COUNTRIES = ['Czechia', 'Germany', 'France'];

    #[DataProvider('provideSearchSimpleCases')]
    public function testSearchSimple(string $searchType, string $search, array $expected): void
    {
        $result = $this->autocomplete(['search_simple' => ['name' => $searchType]], new AutocompleterQuery($search));

        $this->assertSame($expected, $this->texts($result));
    }

    public function testSearchEscapesSpecialCharacters(): void
    {
        $result = $this->autocomplete([], new AutocompleterQuery('.*'));

        $this->assertSame([], $this->texts($result));
    }

    public function testSearchPattern(): void
    {
        $result = $this->autocomplete(
            ['search_pattern' => ['name' => $this->searchPatternStartsWith()]],
            new AutocompleterQuery('b')
        );

        $this->assertSame(['Berlin', 'Bonn', 'Bordeaux', 'Bremen', 'Brno'], $this->texts($result));
    }

    public function testEmptySearchReturnsAll(): void
    {
        $result = $this->autocomplete(['limit' => 100], new AutocompleterQuery);

        $this->assertCount(count(self::CITIES), $result->results);
        $this->assertFalse($this->more($result));
    }

    #[DataProvider('providePaginationCases')]
    public function testPagination(int $page, array $expected, bool $more): void
    {
        $autocompleterQuery = new AutocompleterQuery('', $page);
        $result = $this->autocomplete(['limit' => 3], $autocompleterQuery);

        $this->assertSame($expected, $this->texts($result));
        $this->assertSame($more, $this->more($result));
    }

    public function testPaginationWithSearch(): void
    {
        $autocompleterQuery = new AutocompleterQuery('b', 1);
        $first = $this->autocomplete(['limit' => 2], $autocompleterQuery);
        $autocompleterQuery = new AutocompleterQuery('b', 3);
        $last = $this->autocomplete(['limit' => 2], $autocompleterQuery);

        $this->assertSame(['Berlin', 'Bonn'], $this->texts($first));
        $this->assertTrue($this->more($first));
        $this->assertSame(['Brno'], $this->texts($last));
        $this->assertFalse($this->more($last));
    }

    public function testOrderByDesc(): void
    {
        $result = $this->autocomplete(['order_by' => ['population' => 'DESC'], 'limit' => 3], new AutocompleterQuery);

        $this->assertSame(['Berlin', 'Paris', 'Munich'], $this->texts($result));
    }

    public function testWhere(): void
    {
        $result = $this->autocomplete(['where' => [$this->whereActive()], 'limit' => 100], new AutocompleterQuery);

        $texts = $this->texts($result);

        $this->assertCount(9, $texts);
        $this->assertNotContains('Plzen', $texts);
        $this->assertNotContains('Bordeaux', $texts);
    }

    public function testExcludedEntityId(): void
    {
        $result = $this->autocomplete(
            ['excluded_entity_id' => [$this->cityId('Prague'), $this->cityId('Brno')]],
            new AutocompleterQuery('r')
        );

        $this->assertSame(['Berlin', 'Bordeaux', 'Bremen', 'Ostrava', 'Paris'], $this->texts($result));
    }

    public function testDependentSelect(): void
    {
        $autocompleterQuery = new AutocompleterQuery('', 1, ['country' => [(string) $this->countryId('Czechia')]]);
        $result = $this->autocomplete(
            $this->dependentOnCountryConfig(),
            $autocompleterQuery
        );

        $this->assertSame(['Brno', 'Ostrava', 'Plzen', 'Prague'], $this->texts($result));
    }

    public function testDependentSelectMultipleParents(): void
    {
        $dependentId = [
            'country' => [
                (string) $this->countryId('Czechia'),
                (string) $this->countryId('France')
            ]
        ];
        $autocompleterQuery = new AutocompleterQuery('o', 1, $dependentId);
        $result = $this->autocomplete(
            $this->dependentOnCountryConfig(),
            $autocompleterQuery
        );

        $this->assertSame(['Bordeaux', 'Brno', 'Lyon', 'Ostrava'], $this->texts($result));
    }

    public function testDependentSelectUnknownNameIsIgnored(): void
    {
        $autocompleterQuery = new AutocompleterQuery('', 1, ['unknown' => [(string) $this->countryId('Czechia')]]);
        $result = $this->autocomplete(
            [...$this->dependentOnCountryConfig(), 'limit' => 100],
            $autocompleterQuery
        );

        $this->assertCount(count(self::CITIES), $result->results);
    }

    public function testDependentSelectEmptyIdsAreIgnored(): void
    {
        $autocompleterQuery = new AutocompleterQuery('', 1, ['country' => ['']]);
        $result = $this->autocomplete(
            [...$this->dependentOnCountryConfig(), 'limit' => 100],
            $autocompleterQuery
        );

        $this->assertCount(count(self::CITIES), $result->results);
    }

    public function testRepositoryMethod(): void
    {
        $autocompleterQuery = new AutocompleterQuery('i', 1);
        $result = $this->autocomplete(
            ['repository' => ['method' => 'searchBigCities'], 'limit' => 2],
            $autocompleterQuery
        );

        $this->assertSame(['Berlin', 'Munich'], $this->texts($result));
        $this->assertTrue($this->more($result));
    }

    public function testToStringFormat(): void
    {
        $result = $this->autocomplete(
            ['to_string' => ['format' => '%s (%s)', 'properties' => ['name', 'population']]],
            new AutocompleterQuery('bonn')
        );

        $this->assertSame(['Bonn (330000)'], $this->texts($result));
    }

    public function testResultItemIdIsEntityId(): void
    {
        $result = $this->autocomplete([], new AutocompleterQuery('paris'));

        $this->assertCount(1, $result->results);
        $this->assertSame($this->cityId('Paris'), $result->results[0]->id);
    }

    public function testTransformerTransform(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter([]);
        $city = $autocompleter->reverseTransform([(string) $this->cityId('Lyon')])[0];

        $transformed = new AutocompleterTransformer($autocompleter)->transform($city);

        $this->assertIsArray($transformed);
        $this->assertSame($this->cityId('Lyon'), $transformed['id']);
        $this->assertSame('Lyon', $transformed['text']);
    }

    public function testTransformerReverseTransformSingle(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter([]);

        $city = new AutocompleterTransformer($autocompleter)->reverseTransform((string) $this->cityId('Bonn'));

        $this->assertInstanceOf($this->cityClass(), $city);
        $this->assertSame(['Bonn'], $this->names([$city]));
    }

    public function testTransformerReverseTransformMultiple(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter(['multiple' => true]);

        $ids = [
            (string) $this->cityId('Bonn'),
            (string) $this->cityId('Paris')
        ];
        $cities = new AutocompleterTransformer($autocompleter, true)->reverseTransform($ids);

        $this->assertIsArray($cities);
        $names = $this->names($cities);
        sort($names);

        $this->assertSame(['Bonn', 'Paris'], $names);
    }

    public function testTransformerReverseTransformInvalidId(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter([]);

        $this->expectException(TransformationFailedException::class);

        new AutocompleterTransformer($autocompleter)->reverseTransform($this->notExistId());
    }

    public function testReverseTransformMalformedId(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter([]);

        $this->expectException(TransformationFailedException::class);

        new AutocompleterTransformer($autocompleter)->reverseTransform('not-an-id');
    }

    public function testDependentSelectMalformedId(): void
    {
        $autocompleterQuery = new AutocompleterQuery('', 1, ['country' => ['not-an-id']]);
        $result = $this->autocomplete(
            $this->dependentOnCountryConfig(),
            $autocompleterQuery
        );

        $this->assertSame([], $this->texts($result));
    }

    public function testReverseTransformRespectsWhere(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter(['where' => [$this->whereActive()]]);

        $this->expectException(TransformationFailedException::class);

        new AutocompleterTransformer($autocompleter)->reverseTransform((string) $this->cityId('Plzen'));
    }

    public function testReverseTransformSkipsExcludedId(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter(['excluded_entity_id' => [$this->cityId('Brno')]]);

        $this->expectException(TransformationFailedException::class);

        new AutocompleterTransformer($autocompleter)->reverseTransform((string) $this->cityId('Brno'));
    }

    #[DataProvider('provideSearchSimpleMultipleFieldsCases')]
    public function testSearchSimpleMultipleFields(string $search, array $expected): void
    {
        $result = $this->autocomplete(
            ['search_simple' => ['name' => 'equal', 'code' => 'equal']],
            new AutocompleterQuery($search)
        );

        $this->assertSame($expected, $this->texts($result));
    }

    public function testSearchPatternOverridesSimple(): void
    {
        $options = [
            'search_simple' => ['name' => 'equal'],
            'search_pattern' => ['name' => $this->searchPatternStartsWith()]
        ];
        $result = $this->autocomplete($options, new AutocompleterQuery('bo'));

        $this->assertSame(['Bonn', 'Bordeaux'], $this->texts($result));
    }

    #[DataProvider('provideSearchWildcardIsLiteralCases')]
    public function testSearchWildcardIsLiteral(string $searchType, string $search): void
    {
        $result = $this->autocomplete(['search_simple' => ['name' => $searchType]], new AutocompleterQuery($search));

        $this->assertSame([], $this->texts($result));
    }

    public function testSearchPatternWildcardIsLiteral(): void
    {
        $result = $this->autocomplete(
            ['search_pattern' => ['name' => $this->searchPatternStartsWith()]],
            new AutocompleterQuery('_')
        );

        $this->assertSame([], $this->texts($result));
    }

    public function testAllConditionsCombined(): void
    {
        $autocompleterQuery = new AutocompleterQuery('r', 1, ['country' => [(string) $this->countryId('Czechia')]]);
        $options = [
            ...$this->dependentOnCountryConfig(),
            'where' => [$this->whereActive()],
            'excluded_entity_id' => [$this->cityId('Prague')]
        ];
        $result = $this->autocomplete($options, $autocompleterQuery);

        $this->assertSame(['Brno', 'Ostrava'], $this->texts($result));
    }

    public function testToStringAuto(): void
    {
        $result = $this->autocomplete(['to_string' => ['auto' => true]], new AutocompleterQuery('bonn'));

        $this->assertSame(['Bonn (BNJ)'], $this->texts($result));
    }

    public function testImage(): void
    {
        $result = $this->autocomplete(['image' => 'image'], new AutocompleterQuery('pra'));
        $resultWithout = $this->autocomplete(['image' => 'image'], new AutocompleterQuery('brno'));

        $this->assertSame('/images/prague.png', $result->results[0]->image);
        $this->assertNull($resultWithout->results[0]->image);
    }

    public function testControllerReturnsJson(): void
    {
        $request = new Request(['search' => '  bonn  ', 'page' => '0']);

        $response = $this->createController([])->autocomplete($request, 'city');
        $content = (string) $response->getContent();
        $data = json_decode($content, true);

        $expected = [
            'results' => [
                [
                    'id' => $this->cityId('Bonn'),
                    'text' => 'Bonn',
                    'image' => null,
                    'children' => null
                ]
            ],
            'pagination' => ['more' => false]
        ];

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($expected, $data);
    }

    public function testControllerDependentIdAndPage(): void
    {
        $countryId = (string) $this->countryId('Germany');
        $request = new Request(['page' => '2', 'dependentId' => ['country' => [$countryId]]]);

        $controller = $this->createController([...$this->dependentOnCountryConfig(), 'limit' => 3]);
        $response = $controller->autocomplete($request, 'city');
        $content = (string) $response->getContent();

        /** @var array{results: array<array{text: string}>, pagination: array{more: bool}} $data */
        $data = json_decode($content, true);
        $texts = array_column($data['results'], 'text');

        $this->assertSame(['Munich'], $texts);
        $this->assertFalse($data['pagination']['more']);
    }

    public function testControllerDeniesPrivateAccess(): void
    {
        $controller = $this->createController(['security' => ['public_access' => false]]);

        $this->expectException(AccessDeniedException::class);

        $controller->autocomplete(new Request, 'city');
    }

    public function testControllerUnknownAutocompleter(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->createController([])->autocomplete(new Request, 'unknown');
    }

    public function testTransformerReverseTransformEmpty(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter([]);

        $single = new AutocompleterTransformer($autocompleter)->reverseTransform('');
        $multiple = new AutocompleterTransformer($autocompleter, true)->reverseTransform([]);

        $this->assertNull($single);
        $this->assertSame([], $multiple);
    }

    public function testReverseTransformPartlyInvalid(): void
    {
        $autocompleter = $this->createConfiguredAutocompleter(['multiple' => true]);

        $ids = [
            (string) $this->cityId('Bonn'),
            $this->notExistId()
        ];

        $this->expectException(TransformationFailedException::class);

        new AutocompleterTransformer($autocompleter, true)->reverseTransform($ids);
    }

    public static function provideSearchSimpleCases(): Generator
    {
        yield 'any' => ['any', 'on', ['Bonn', 'Lyon']];
        yield 'any case insensitive' => ['any', 'BR', ['Bremen', 'Brno']];
        yield 'start' => ['start', 'b', ['Berlin', 'Bonn', 'Bordeaux', 'Bremen', 'Brno']];
        yield 'end' => ['end', 'en', ['Bremen', 'Plzen']];
        yield 'equal' => ['equal', 'bonn', ['Bonn']];
        yield 'equal partial does not match' => ['equal', 'bon', []];
    }

    public static function provideSearchSimpleMultipleFieldsCases(): Generator
    {
        yield 'by name' => ['munich', ['Munich']];
        yield 'by code' => ['muc', ['Munich']];
        yield 'no match' => ['mu', []];
    }

    public static function provideSearchWildcardIsLiteralCases(): Generator
    {
        yield 'percent any' => ['any', '%'];
        yield 'underscore any' => ['any', '_'];
        yield 'underscore start' => ['start', 'b_'];
        yield 'underscore end' => ['end', '_n'];
        yield 'underscore equal' => ['equal', 'B_nn'];
    }

    public static function providePaginationCases(): Generator
    {
        yield 'first page' => [1, ['Berlin', 'Bonn', 'Bordeaux'], true];
        yield 'middle page' => [2, ['Bremen', 'Brno', 'Lyon'], true];
        yield 'last page' => [4, ['Plzen', 'Prague'], false];
        yield 'out of range page' => [5, [], false];
    }

    abstract protected function createAutocompleter(): BaseDoctrineAutocompleter;

    /**
     * @return class-string
     */
    abstract protected function cityClass(): string;

    abstract protected function cityId(string $name): int|string;

    abstract protected function countryId(string $name): int|string;

    abstract protected function notExistId(): string;

    /**
     * Condition that keeps only active cities, in the syntax of the driver.
     */
    abstract protected function whereActive(): string;

    /**
     * Search pattern "name starts with $search", in the syntax of the driver.
     */
    abstract protected function searchPatternStartsWith(): string;

    protected function dependentOnCountryConfig(): array
    {
        return ['dependent_selects' => [['name' => 'country', 'parent_property' => 'country']]];
    }

    protected function autocomplete(array $config, AutocompleterQuery $query): Result
    {
        return $this->createConfiguredAutocompleter($config)->autocomplete($query);
    }

    protected function createConfiguredAutocompleter(array $config): BaseDoctrineAutocompleter
    {
        $autocompleter = $this->createAutocompleter();
        $autocompleter->addConfig([...$this->defaultConfig(), ...$config]);

        return $autocompleter;
    }

    protected function defaultConfig(): array
    {
        return [
            'name' => 'city',
            'class' => $this->cityClass(),
            'id_property' => 'id',
            'property' => 'name',
            'property_search_type' => 'any',
            'image_result_width' => '100px',
            'image_selection_width' => '18px',
            'widget' => 'select2_v4',
            'root_alias' => 'e',
            'limit' => 10,
            'base_template' => '@SelectAutocompleter/Form/versions.html.twig',
            'order_by' => ['name' => 'ASC'],
            'security' => ['public_access' => true],
        ];
    }

    protected function createController(array $config): AutocompleterController
    {
        $container = new Container;
        $container->set('city', $this->createConfiguredAutocompleter($config));

        $autocompleterContainer = new AutocompleterContainer($container);
        $autocompleterContainer->addAutocompleter('city', 'city');

        $service = new AutocompleterService($container, $autocompleterContainer, new TokenStorage);

        return new AutocompleterController($service);
    }

    protected function createConfigResolver(): AutocompleterConfigResolver
    {
        return new AutocompleterConfigResolver(
            new SelectOptionResolver,
            new CdnResolver,
            new ToStringResolver,
            new SecurityResolver,
            new RepositoryResolver,
            new DependentSelectsResolver,
            new RouteResolver
        );
    }

    /**
     * @return string[]
     */
    protected function texts(Result $result): array
    {
        return array_map(static fn (Item $item): string => $item->text, $result->results);
    }

    protected function more(Result $result): bool
    {
        $this->assertNotNull($result->pagination);

        return $result->pagination->more;
    }

    /**
     * @return string[]
     */
    protected function names(array $objects): array
    {
        $propertyAccessor = PropertyAccess::createPropertyAccessor();

        return array_map(static function (mixed $object) use ($propertyAccessor): string {
            /** @var object $object */
            /** @var string $name */
            $name = $propertyAccessor->getValue($object, 'name');

            return $name;
        }, $objects);
    }

    protected static function env(string $name): ?string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    }
}
