<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\Grid\State\FilterState;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\MuiParamsBuilder;
use PHPUnit\Framework\TestCase;

class MuiParamsBuilderTest extends TestCase
{
    public function testBuildCreatesTheParametersOfMuiIndexRender(): void
    {
        $params = (new MuiParamsBuilder())->build($this->getGridState());

        $this->assertSame([
            'search' => 'about',
            'filters' => [
                'placeholder' => 'true',
                'title' => 'home',
                'page_id' => ['from' => '2'],
            ],
            'paging' => ['pageSize' => 30, 'current' => 2],
            'isAjax' => 'true',
            'sorting' => ['field' => 'title', 'direction' => 'desc'],
        ], $params);
    }

    public function testBuildFallsBackToTheDefaultSortingOfTheListing(): void
    {
        $definition = new ListingDefinition('ns', 'id', defaultSorting: ['field' => 'id', 'direction' => 'asc']);

        $params = (new MuiParamsBuilder())->build($this->getGridState(''), $definition);

        $this->assertSame(['field' => 'id', 'direction' => 'asc'], $params['sorting']);
    }

    public function testBuildWithoutSortingOmitsTheSorting(): void
    {
        $params = (new MuiParamsBuilder())->build($this->getGridState(''));

        $this->assertArrayNotHasKey('sorting', $params);
    }

    public function testSelectionParamsHaveNoPaging(): void
    {
        $params = (new MuiParamsBuilder())->buildSelectionParams($this->getGridState());

        $this->assertArrayNotHasKey('paging', $params);
        $this->assertArrayNotHasKey('isAjax', $params);
        $this->assertSame('about', $params['search']);
    }

    public function testFlattenCreatesFormFieldNames(): void
    {
        $fields = (new MuiParamsBuilder())->flatten([
            'namespace' => 'cms_page_listing',
            'filters' => ['placeholder' => 'true', 'page_id' => ['from' => '2', 'to' => '5']],
            'excluded' => false,
            'ignored' => new \stdClass(),
        ]);

        $this->assertSame([
            'namespace' => 'cms_page_listing',
            'filters[placeholder]' => 'true',
            'filters[page_id][from]' => '2',
            'filters[page_id][to]' => '5',
            'excluded' => 'false',
        ], $fields);
    }

    private function getGridState(string $sortBy = 'title'): GridState
    {
        $gridState = $this->createStub(GridState::class);
        $gridState->method('getSearch')->willReturn('about');
        $gridState->method('getLimit')->willReturn(30);
        $gridState->method('getPage')->willReturn(2);
        $gridState->method('getSortBy')->willReturn($sortBy);
        $gridState->method('getSortDirection')->willReturn('DESC');
        $gridState->method('getFilters')->willReturn([
            'title' => new FilterState('title', 'home', 'like'),
            'page_id' => new FilterState('page_id', ['from' => '2', 'to' => ''], 'from_to'),
            'empty_range' => new FilterState('empty_range', ['from' => '', 'to' => ''], 'from_to'),
            'empty' => new FilterState('empty', '', 'eq'),
        ]);

        return $gridState;
    }
}
