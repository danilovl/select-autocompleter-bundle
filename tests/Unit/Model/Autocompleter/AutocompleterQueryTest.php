<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Unit\Model\Autocompleter;

use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class AutocompleterQueryTest extends TestCase
{
    public function testDefaultParameters(): void
    {
        $autocompleterQuery = new AutocompleterQuery;

        $this->assertSame('', $autocompleterQuery->search);
        $this->assertSame(1, $autocompleterQuery->page);
        $this->assertSame([], $autocompleterQuery->dependentId);
        $this->assertSame([], $autocompleterQuery->extra);
    }

    public function testFromRequestWithAllParameters(): void
    {
        $query = [
            'search' => 'test search',
            'page' => '3',
            'dependentId' => ['cheque_dependent' => '10098'],
            'extra' => ['key1' => 'value1', 'key2' => 'value2']
        ];
        $request = new Request($query);

        $autocompleterQuery = AutocompleterQuery::fromRequest($request);

        $this->assertSame('test search', $autocompleterQuery->search);
        $this->assertSame(3, $autocompleterQuery->page);
        $this->assertSame(['cheque_dependent' => '10098'], $autocompleterQuery->dependentId);
        $this->assertSame(['key1' => 'value1', 'key2' => 'value2'], $autocompleterQuery->extra);
    }

    public function testFromRequestWithDefaultValues(): void
    {
        $autocompleterQuery = AutocompleterQuery::fromRequest(new Request);

        $this->assertSame('', $autocompleterQuery->search);
        $this->assertSame(1, $autocompleterQuery->page);
        $this->assertSame([], $autocompleterQuery->dependentId);
        $this->assertSame([], $autocompleterQuery->extra);
    }

    public function testFromRequestWithPartialParameters(): void
    {
        $query = [
            'search' => 'partial search',
            'dependentId' => ['cheque_dependent' => '10098']
        ];
        $request = new Request($query);

        $autocompleterQuery = AutocompleterQuery::fromRequest($request);

        $this->assertSame('partial search', $autocompleterQuery->search);
        $this->assertSame(1, $autocompleterQuery->page);
        $this->assertSame(['cheque_dependent' => '10098'], $autocompleterQuery->dependentId);
        $this->assertSame([], $autocompleterQuery->extra);
    }

    public function testFromRequestTrimsSearchString(): void
    {
        $request = new Request(['search' => '   spaced search   ']);

        $autocompleterQuery = AutocompleterQuery::fromRequest($request);

        $this->assertSame('spaced search', $autocompleterQuery->search);
    }

    #[DataProvider('provideFromRequestNormalizesInvalidPageCases')]
    public function testFromRequestNormalizesInvalidPage(string $page): void
    {
        $autocompleterQuery = AutocompleterQuery::fromRequest(new Request(['page' => $page]));

        $this->assertSame(1, $autocompleterQuery->page);
    }

    public static function provideFromRequestNormalizesInvalidPageCases(): Generator
    {
        yield ['0'];
        yield ['-5'];
    }
}
