# AGENTS.md

Guidance for AI agents and contributors working on `danilovl/select-autocompleter-bundle`.

## Project overview

A Symfony bundle that provides AJAX autocompleter select fields (Select2) for Symfony forms.
Data comes from Doctrine ORM entities (`orm`) or Doctrine MongoDB ODM documents (`odm`).
The bundle is a library: there is no application kernel, `bin/console` or `public/` directory.

- PHP `^8.5`, Symfony `^8.0`, Doctrine ORM `^3.0`, Doctrine MongoDB ODM `^2.15`.
- The main flow:
  1. The bundle config (`danilovl_select_autocompleter`) declares autocompleters under the `orm` / `odm` keys.
     `AutocompleterExtension` registers one service per item (child of `OrmAutocompleter` / `OdmAutocompleter`), named `orm.<name>` / `odm.<name>`.
  2. Custom autocompleters are classes with the `#[AsAutocompleter(alias: 'orm.<name>')]` attribute; `AutocompleterCompilerPass` merges their config and replaces the default service in `AutocompleterContainer`.
  3. A form field `AutocompleterType` / `MultipleAutocompleterType` renders the select; Select2 calls the route `danilovl_select_autocomplete` (`/{name}/autocomplete`).
  4. `AutocompleterController` → `AutocompleterService` checks security (voter / roles / public access) and calls `AutocompleterInterface::autocomplete(AutocompleterQuery)`, which returns a `Result` of `Item`s with `Pagination`.
  5. On form submit, `AutocompleterTransformer::reverseTransform()` loads the selected objects by id via `reverseTransform()`, applying the same `where` / `excluded_entity_id` restrictions.

## Directory structure

```
src/
  Attribute/              AsAutocompleter attribute for custom autocompleters
  Constant/               string/enum-like constants (search types, order, security, services)
  Controller/             AutocompleterController (AJAX endpoint)
  DependencyInjection/    Extension, Configuration (config tree), Compiler/AutocompleterCompilerPass
  Exception/              bundle exceptions
  Form/                   AutocompleterType, MultipleAutocompleterType, DataTransformer, lazy choice loaders
  Helper/                 static helpers without dependencies (ArrayHelper, StringHelper, AttributeHelper)
  Interfaces/             AutocompleterInterface, AutocompleterContainerInterface
  Model/                  value objects: Config/* (resolved autocompleter config), Autocompleter/AutocompleterQuery,
                          SelectDataFormat/* (Result, Item, ItemChildren, Pagination), Paginator/, Form/
  Proxy/                  resolved form type proxy (updates autocompleter config from form options)
  Resolver/               OptionsResolver-based resolvers: Config/* (bundle config → Config model), Form/*
  Resources/config/       service definitions (YAML is loaded by the extension; *.php files are mirrors), routing.yaml
  Resources/views/Form/   Twig form themes and widget templates
  Security/Voter/         DefaultVoter
  Service/                BaseAutocompleter, BaseDoctrineAutocompleter, OrmAutocompleter, OdmAutocompleter,
                          AutocompleterService, AutocompleterContainer
  Tool/Paginator/         Paginator + OrmAdapter / OdmAdapter chosen by PaginatorAdapterStrategy
  Twig/                   Twig extension
tests/
  Unit/                   unit tests without a database; structure mirrors src/
  Functional/             tests on real MySQL (ORM) and MongoDB (ODM) with demo data
    AbstractAutocompleterFunctionalTestCase.php   shared scenarios + demo data for both drivers
    Orm/                  Entity/, Repository/, OrmAutocompleterFunctionalTest
    Odm/                  Document/, Repository/, OdmAutocompleterFunctionalTest
    Registry/             TestManagerRegistry (ManagerRegistry over one ObjectManager)
  Mock/                   test doubles and fixtures for unit tests (autocompleters, entities, repositories, voters)
docker/php/Dockerfile     PHP 8.5 alpine + ext-mongodb + pdo_mysql + composer
docker-compose.yml        php, mysql:8.4, mongo:8
.github/workflows/        CI: cs-fixer, phpstan, unit tests, functional tests (MySQL and Mongo services)
```

## ORM vs ODM differences

Keep these in mind when changing `OrmAutocompleter` / `OdmAutocompleter`:

- `where`: ORM takes DQL strings (`'e.active = true'`); ODM takes MongoDB query documents as (extended) JSON strings (`'{"active": true}'`).
- `search_pattern`: ORM uses `LIKE` patterns (`'%$search%'`); ODM uses regex patterns (`'^$search'`). User input is always escaped (`preg_quote` for ODM).
- Default sort: ORM by `id_property`, ODM by `property`.
- Identifiers: ODM ids are ObjectId strings. Never cast ids to `int` in shared code (`BaseDoctrineAutocompleter`); let Doctrine convert them by mapping.
- `many_to_many` in `dependent_selects` is ORM only.

## Commands

Run everything inside the Docker container (the host may not have `ext-mongodb`):

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php composer tests             # unit tests (tests/Unit)
docker compose exec php composer tests-functional  # functional tests (needs mysql + mongo)
docker compose exec php composer phpstan           # PHPStan level 9
docker compose exec php composer cs-fixer-check    # code style check
docker compose exec php composer cs-fixer          # code style fix
```

Functional tests read `DATABASE_URL`, `MONGODB_URL`, `MONGODB_DB` from the environment (set in `docker-compose.yml` and the GitHub workflow). Without them the tests are skipped, not failed. Schema and demo data are recreated on every run.

## PHP standards and code style

- **PHP version**: 8.5+.
- **Strict types**: every PHP file starts with `<?php declare(strict_types=1);` on one line.
- **Typing**: strict types for all properties, method parameters and return types; typed constants (`private const int LIMIT = 15;`).
- **Immutability**: use `readonly class` (or readonly promoted properties) for services, value objects and models with constructor promotion where the class has no mutable state.
- **Imports**: group imports from the same namespace (`use Symfony\Component\HttpFoundation\{Request, Response};`); global classes are imported with `use` (`use RuntimeException;`, `use Generator;`).
- **Object creation**: no empty parentheses — `new ArrayCollection`, `new Pagination` (`new_with_parentheses` rule).
- **Lambdas**: `static fn` only for short one-line expressions without `$this` (e.g. `array_map(static fn (Item $item): string => $item->text, $items)`). No multi-line chains inside `fn` — move the logic into a separate method and only call it from the lambda. If an arrow function does not fit a short line, use a regular multi-line closure: `function () use ($id): array { return ...; }` (`static function` when `$this` is not needed).
- **Named arguments** for calls with several parameters where it improves readability.
- **Models instead of arrays**: structured data is passed as classes from `src/Model/` (`Config`, `Item`, `Result`, `AutocompleterQuery`), not as `array{...}` shapes. Exceptions: Symfony `$options` arrays, raw bundle configuration before it is resolved, data provider argument sets in tests.
- **Where things live**: `Helper/` — static functions without dependencies; `Service/` — classes with dependencies and behaviour; `Resolver/` — option resolving and validation; `Model/` — value objects; `Constant/` — constants.
- **Array operations**: do not write `array_values(array_unique(...))` in one line — each operation is a separate statement.
- **Expressions in conditions**: no method chains or complex calculations directly inside conditions — compute intermediate values into variables first.
- **Computations in array keys**: inside `[...]` only a variable, constant or literal is allowed. Arithmetic, function calls, concatenation and casts (`$result[(int) $row['id']]`, `$map['dependent_' . $name]`) are computed into a separate variable first.
- **SQL / DQL aliases**: always use `AS` for table, subquery and column aliases (`SUM(amount) AS total`, `FROM city AS city`).
- **`sprintf` as an argument**: do not pass `sprintf(...)` directly into a function, method or constructor (`throw new RuntimeException(sprintf(...))`). Assign the string to a variable first: `$message = sprintf('Class "%s" not found.', $class); throw new RuntimeException($message);`. Existing code does not follow this everywhere yet — apply it to new and changed code.
- **Calls with arguments in control structures**: do not call a method/function with arguments directly in `if`/`elseif`/`while`/ternary conditions or in `foreach`/`match`/`switch` expressions. Assign the result to a variable first.
- **`new` with several arguments as an argument**: do not create an object with several arguments inside another call (`new JsonResponse(new Foo(a: $a, b: $b))`). Assign it to a variable first. Applies to `throw new ...(new ...)` and any other call.
- **Call chains in arguments**: do not pass a chain of two or more calls as an argument (`$this->assertSame(10, $result->getPagination()->getLimit())`, `->andWhere($builder->expr()->in(...))`). Assign the chain result to a well-named variable first. A single call (`$item->getId()`) in an argument is fine.
- **Single-parameter constructors** are declared on one line: `public function __construct(private SomeService $service) {}`.
- **Formatting**: PSR-12 and the rules in `.php-cs-fixer.dist.php`.
- **Code quality**:
  - PHPStan level 9 (`composer phpstan`). Do not add new entries to `phpstan-baseline.neon` without the user's explicit approval — fix errors in code.
  - PHPUnit for tests (`vendor/bin/phpunit`).

## Tests

- **Structure**:
  - `tests/Unit` — no database and no kernel (`PHPUnit\Framework\TestCase`, dependencies via `createStub()` / `createMock()`); structure mirrors `src/` (`tests/Unit/Service/OrmAutocompleterTest.php`).
  - `tests/Functional` — real MySQL / MongoDB with demo data. Scenarios that apply to both drivers go to `AbstractAutocompleterFunctionalTestCase`; driver-specific ones go to `OrmAutocompleterFunctionalTest` / `OdmAutocompleterFunctionalTest`. A new feature of `OrmAutocompleter` / `OdmAutocompleter` must be covered for both drivers when it applies to both.
  - `tests/Mock` — only helper code (mocks, fake entities, test autocompleters). No empty directories.
- **Assertions** are called via `$this->` (`$this->assertSame(...)`), not `self::` / `static::`. `self::` is fine only in static methods (data providers).
- **No always-true assertions**: do not assert what the type system already guarantees (e.g. `assertInstanceOf(Result::class, $result)` when the method returns `Result`). Assert real behaviour: exact values, DQL / parameters, `expects(once())` / `never()`.
- **Chains in assertions** are forbidden just like in code: assign the checked value to a variable first.
- **Data providers**: static `Generator` methods named after the test (`provide<Test>Cases`, `php_unit_data_provider_name` rule), placed at the end of the class after all public test methods.
- **Success and failure paths** are separate tests, not one provider with a flag that branches into `expectException()`.
- **Test data**: do not hardcode ids — use the id maps built from the demo data (`$this->cityId('Prague')`). Data needed by many tests goes into the demo data constants (`CITIES`, `COUNTRIES`); data for one test is created in that test.
- **Test names** describe behaviour briefly: up to 40 characters including `test` (3–5 words), details go into the body and assertions.
- **A test that catches a bug** is never weakened to match current behaviour — fix the code.
- **When to run checks**: not after every change, but once at the end of a task (or before reporting the result), and only the relevant ones:
  - PHP code or config changed — `composer tests` (and `composer tests-functional` when Doctrine / autocompleter / transformer code changed), `composer phpstan`, `composer cs-fixer-check`;
  - only Twig templates changed — check the templates manually, PHP checks are not needed;
  - only docs (`README.md`, `AGENTS.md`) changed — no checks needed.
