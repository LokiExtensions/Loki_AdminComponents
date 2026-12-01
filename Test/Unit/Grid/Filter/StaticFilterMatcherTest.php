<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Filter;

use Loki\AdminComponents\Grid\Filter\StaticFilterInterface;
use Loki\AdminComponents\Grid\Filter\StaticFilterMatcher;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StaticFilterMatcherTest extends TestCase
{
    #[DataProvider('getConditions')]
    public function testMatches(mixed $itemValue, mixed $filterValue, string $conditionType, bool $expected): void
    {
        $block = $this->getBlock([
            ['field' => 'field', 'value' => $filterValue, 'condition_type' => $conditionType],
        ]);

        $this->assertSame(
            $expected,
            (new StaticFilterMatcher())->matches(new DataObject(['field' => $itemValue]), $block)
        );
    }

    public static function getConditions(): array
    {
        return [
            'eq match' => ['1', 1, 'eq', true],
            'eq mismatch' => ['2', 1, 'eq', false],
            'empty condition is eq' => ['a', 'a', '', true],
            'equals' => ['a', 'b', 'equals', false],
            'eq with array value' => ['a', ['a'], 'eq', false],
            'neq' => ['a', 'b', 'neq', true],
            'like contains' => ['Hello World', '%lo w%', 'like', true],
            'like prefix mismatch' => ['Hello World', 'World%', 'like', false],
            'like single char' => ['abc', 'a_c', 'like', true],
            'like regex chars are literal' => ['a.c', 'a.c', 'like', true],
            'like regex chars do not match' => ['abc', 'a.c', 'like', false],
            'like slash' => ['a/b', '%/%', 'like', true],
            'nlike' => ['abc', '%x%', 'nlike', true],
            'in array' => ['2', [1, 2], 'in', true],
            'in string' => ['3', '1,2', 'in', false],
            'nin' => ['3', [1, 2], 'nin', true],
            'gt numeric' => ['10', '9', 'gt', true],
            'lt numeric' => ['10', '9', 'lt', false],
            'gteq' => ['5', '5', 'gteq', true],
            'lteq' => ['6', '5', 'lteq', false],
            'from_to inside' => ['2026-05-01', ['from' => '2026-01-01', 'to' => '2026-12-31'], 'from_to', true],
            'from_to outside' => ['2025-05-01', ['from' => '2026-01-01', 'to' => ''], 'from_to', false],
            'null' => [null, null, 'null', true],
            'notnull' => [null, null, 'notnull', false],
            'finset' => ['1,2,3', '2', 'finset', true],
            'unknown condition denies' => ['a', 'a', 'regexp', false],
            'null fails neq' => [null, '1', 'neq', false],
            'null fails lt' => [null, '1', 'lt', false],
            'null fails nin' => [null, [1], 'nin', false],
            'null fails nlike' => [null, '%x%', 'nlike', false],
            'null fails eq empty string' => [null, '', 'eq', false],
            'null fails like any' => [null, '%', 'like', false],
            'null fails from_to' => [null, ['from' => '', 'to' => ''], 'from_to', false],
            'like is case insensitive' => ['FOO', 'foo', 'like', true],
        ];
    }

    #[DataProvider('getModeConditions')]
    public function testMatchesPerMode(
        mixed $itemValue,
        mixed $filterValue,
        string $conditionType,
        string $mode,
        bool $expected
    ): void {
        $block = $this->getBlock([
            ['field' => 'field', 'value' => $filterValue, 'condition_type' => $conditionType],
        ]);

        $this->assertSame(
            $expected,
            (new StaticFilterMatcher())->matches(new DataObject(['field' => $itemValue]), $block, $mode)
        );
    }

    public static function getModeConditions(): array
    {
        return [
            'repository like is literal contains' => ['a%b-c', '%b', 'like', StaticFilterMatcher::MODE_REPOSITORY, true],
            'repository like wildcard is literal' => ['abc', 'a%c', 'like', StaticFilterMatcher::MODE_REPOSITORY, false],
            'repository like is case insensitive' => ['Hello', 'ELL', 'like', StaticFilterMatcher::MODE_REPOSITORY, true],
            'repository null fails neq' => [null, 'x', 'neq', StaticFilterMatcher::MODE_REPOSITORY, false],
            'array like is case sensitive contains' => ['Hello', 'ell', 'like', StaticFilterMatcher::MODE_ARRAY, true],
            'array like case mismatch' => ['Hello', 'ELL', 'like', StaticFilterMatcher::MODE_ARRAY, false],
            'array like has no wildcards' => ['abc', 'a%c', 'like', StaticFilterMatcher::MODE_ARRAY, false],
            'array equals' => ['1', 1, 'equals', StaticFilterMatcher::MODE_ARRAY, true],
            'array equals null as empty string' => [null, '', 'equals', StaticFilterMatcher::MODE_ARRAY, true],
            'array ignores unsupported conditions like the array handler' => ['b', 'a', 'eq', StaticFilterMatcher::MODE_ARRAY, true],
        ];
    }

    public function testWithoutStaticFiltersEverythingMatches(): void
    {
        $this->assertTrue((new StaticFilterMatcher())->matches(new DataObject(['id' => 1]), $this->getBlock([])));
    }

    public function testAllStaticFiltersMustMatch(): void
    {
        $staticFilter = $this->createStub(StaticFilterInterface::class);
        $staticFilter->method('getCode')->willReturn('store_id');
        $staticFilter->method('getValue')->willReturn('1');
        $staticFilter->method('getConditionType')->willReturn('eq');

        $block = $this->getBlock([
            $staticFilter,
            ['field' => 'status', 'value' => 'active', 'condition_type' => 'eq'],
        ]);

        $matcher = new StaticFilterMatcher();
        $this->assertTrue($matcher->matches(new DataObject(['store_id' => 1, 'status' => 'active']), $block));
        $this->assertFalse($matcher->matches(new DataObject(['store_id' => 2, 'status' => 'active']), $block));
        $this->assertFalse($matcher->matches(new DataObject(['store_id' => 1, 'status' => 'disabled']), $block));
    }

    private function getBlock(array $staticFilters): Template
    {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData('static_filters', $staticFilters);

        return $block;
    }
}
