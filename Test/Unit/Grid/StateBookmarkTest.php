<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid;

use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\State\FilterState;
use Loki\AdminComponents\Grid\State\FilterStateFactory;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Util\JsPropertyResolver;
use Magento\Backend\Model\Session;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class StateBookmarkTest extends TestCase
{
    private array $sessionData = [];

    public function testHydrateCopiesSearchPagingSortingAndKnownFiltersFromTheBookmark(): void
    {
        $bookmarkLoader = $this->createStub(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([
            'search' => ['value' => 'about'],
            'paging' => ['pageSize' => 50, 'current' => 3],
            'columns' => [
                'page_id' => ['visible' => true, 'sorting' => false],
                'title' => ['visible' => true, 'sorting' => 'desc'],
            ],
            'filters' => ['applied' => [
                'placeholder' => true,
                'title' => 'home',
                'page_id' => ['from' => '1', 'to' => '5'],
                'unknown' => 'skipped',
                'store_id' => '',
            ]],
        ]);

        $state = $this->getState($bookmarkLoader);
        $state->hydrateFromBookmark(['title' => 'like', 'page_id' => 'from_to', 'store_id' => 'eq']);

        $this->assertSame('about', $state->getSearch());
        $this->assertSame(50, $state->getLimit());
        $this->assertSame(3, (int)$state->get('page'));
        $this->assertSame('title', $state->getSortBy());
        $this->assertSame('DESC', $state->getSortDirection());
        $this->assertSame(['title', 'page_id'], array_keys($state->getFilters()));
        $this->assertSame('home', $state->getFilterState('title')?->getValue());
        $this->assertSame('like', $state->getFilterState('title')?->getConditionType());
        $this->assertSame(['from' => '1', 'to' => '5'], $state->getFilterState('page_id')?->getValue());
    }

    public function testHydrateWithoutBookmarkKeepsTheState(): void
    {
        $bookmarkLoader = $this->createStub(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willThrowException(new NoSuchEntityException());

        $state = $this->getState($bookmarkLoader);
        $state->save('search', 'kept');
        $state->hydrateFromBookmark(['title' => 'like']);

        $this->assertSame('kept', $state->getSearch());
    }

    public function testHydrateClampsThePageSize(): void
    {
        $bookmarkLoader = $this->createStub(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn(['paging' => ['pageSize' => 999999]]);

        $state = $this->getState($bookmarkLoader);
        $state->hydrateFromBookmark();

        $this->assertSame(1000, $state->getLimit());
    }

    public function testSetSortingStoresTheSortingInTheColumnsLikeTheCoreGrid(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([
            'columns' => ['page_id' => ['sorting' => 'asc'], 'title' => ['visible' => true]],
        ]);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('ns', [
            'columns' => [
                'page_id' => ['sorting' => false],
                'title' => ['sorting' => 'desc'],
            ],
        ]);

        $state = $this->getState($bookmarkLoader);
        $state->setSorting('title', 'DESC');

        $this->assertSame('title', $state->getSortBy());
        $this->assertSame('DESC', $state->getSortDirection());
    }

    public function testSetFilterKeepsTheCorePlaceholder(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('ns', [
            'filters' => ['applied' => ['placeholder' => true, 'title' => 'home']],
        ]);

        $this->getState($bookmarkLoader)->setFilter('title', 'home');
    }

    public function testRangeFilterSurvivesSettingAnotherFilter(): void
    {
        $state = $this->getState($this->createStub(BookmarkLoader::class));
        $state->setFilter('customer_group_id', ['from' => '1', 'to' => '1'], 'from_to');
        $state->setFilter('tax_class_id', '3', 'eq');
        $state->setFilter('title', 'x', 'like');

        $this->assertSame(['from' => '1', 'to' => '1'], $state->getFilterState('customer_group_id')->getValue());
        $this->assertSame('from_to', $state->getFilterState('customer_group_id')->getConditionType());
        $this->assertSame('3', $state->getFilterState('tax_class_id')->getValue());
    }

    public function testRangeFilterSurvivesRemovingAnotherFilter(): void
    {
        $state = $this->getState($this->createStub(BookmarkLoader::class));
        $state->setFilter('customer_count', ['from' => '0', 'to' => '0'], 'from_to');
        $state->setFilter('website_id', ['1', '2'], 'in');
        $state->removeFilter('website_id');

        $this->assertSame(['from' => '0', 'to' => '0'], $state->getFilterState('customer_count')->getValue());
        $this->assertNull($state->getFilterState('website_id'));
    }

    public function testListFilterKeepsItsValuesAsAnArray(): void
    {
        $state = $this->getState($this->createStub(BookmarkLoader::class));
        $state->setFilter('website_id', ['1', '2'], 'in');
        $state->setFilter('title', 'x', 'like');

        $this->assertSame(['1', '2'], $state->getFilterState('website_id')->getValue());
    }

    public function testFlattenedRangeFromAnEarlierSessionIsRestoredAsARange(): void
    {
        $this->sessionData['ns.filters'] = json_encode([
            'customer_group_id' => ['field' => 'customer_group_id', 'value' => '1,2', 'condition_type' => 'from_to'],
            'customer_count' => ['field' => 'customer_count', 'value' => '0,', 'condition_type' => 'from_to'],
        ]);
        $state = $this->getState($this->createStub(BookmarkLoader::class));

        $this->assertSame(['from' => '1', 'to' => '2'], $state->getFilterState('customer_group_id')->getValue());
        $this->assertSame(['from' => '0', 'to' => ''], $state->getFilterState('customer_count')->getValue());
    }

    public function testClearFiltersResetsTheAppliedFiltersInTheBookmark(): void
    {
        $savedData = [];
        $bookmarkLoader = $this->createStub(BookmarkLoader::class);
        $bookmarkLoader->method('saveBookmarkData')->willReturnCallback(
            function (string $namespace, array $data) use (&$savedData) {
                $savedData[] = $data;
            }
        );

        $state = $this->getState($bookmarkLoader);
        $state->setFilters([['field' => 'title', 'value' => 'x', 'condition_type' => 'like']]);
        $state->clearFilters();

        $this->assertSame([], $state->getFilters());
        $this->assertSame([
            ['filters' => null],
            ['filters' => ['applied' => ['placeholder' => true]]],
        ], $savedData);
    }

    public function testGridJsDataRendersDefaultColumnsWithoutSavingBookmarks(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([]);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');

        $resolver = $this->createStub(JsPropertyResolver::class);
        $resolver->method('getJsPropertiesWithValue')->willReturn(['properties' => [], 'value' => null]);
        $component = $this->createStub(ComponentInterface::class);
        $component->method('getJsPropertyResolver')->willReturn($resolver);
        $viewModel = $this->createPartialMock(GridViewModel::class, [
            'getState', 'getColumns', 'getUiDefinition', 'getMessages', 'getMessageArea',
            'getGridFilterStateValues', 'getNewUrl', 'getIndexUrl', 'getCurrentUrl',
        ]);
        $viewModel->setComponent($component);
        $block = $this->createStub(Template::class);
        $block->method('getNameInLayout')->willReturn('ns');
        $viewModel->setBlock($block);
        $viewModel->method('getState')->willReturn($this->getState($bookmarkLoader));
        $viewModel->expects($this->atLeastOnce())->method('getColumns')
            ->willReturn([new Column(['code' => 'title', 'visible' => true])]);

        self::assertSame(['title'], $viewModel->getJsData()['activeColumns']);
    }

    public function testCompleteBookmarkAddsMissingVisibilitySortingAndPositions(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([
            'columns' => ['title' => ['visible' => false, 'sorting' => 'asc']],
            'positions' => ['title' => 3],
        ]);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('ns', [
            'columns' => [
                'page_id' => ['visible' => true, 'sorting' => false],
                'meta_title' => ['visible' => false, 'sorting' => false],
            ],
            'positions' => ['page_id' => 4, 'meta_title' => 5],
        ]);

        $this->getState($bookmarkLoader)->completeBookmark([
            new Column(['code' => 'page_id', 'visible' => true]),
            new Column(['code' => 'title', 'visible' => true]),
            new Column(['code' => 'meta_title', 'visible' => false]),
        ]);
    }

    public function testCompleteBookmarkReservesPositionsForLeadingColumns(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([]);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('ns', [
            'columns' => ['title' => ['visible' => true, 'sorting' => false]],
            'positions' => ['ids' => 0, 'title' => 1],
        ]);

        $this->getState($bookmarkLoader)->completeBookmark([new Column(['code' => 'title', 'visible' => true])], ['ids']);
    }

    public function testCompleteBookmarkKeepsTheDefaultSortingOfTheListing(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([]);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('ns', [
            'columns' => [
                'id' => ['visible' => true, 'sorting' => 'desc'],
                'title' => ['visible' => true, 'sorting' => false],
            ],
            'positions' => ['id' => 0, 'title' => 1],
        ]);

        $this->getState($bookmarkLoader)->completeBookmark([
            new Column(['code' => 'id', 'visible' => true]),
            new Column(['code' => 'title', 'visible' => true]),
        ], [], ['field' => 'id', 'direction' => 'desc']);
    }

    public function testCompleteBookmarkDoesNothingWhenTheStateIsComplete(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([
            'columns' => ['title' => ['visible' => true, 'sorting' => false]],
            'positions' => ['title' => 0],
        ]);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');

        $this->getState($bookmarkLoader)->completeBookmark([new Column(['code' => 'title', 'visible' => true])]);
    }

    private function getState(BookmarkLoader $bookmarkLoader): State
    {
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(fn ($key) => $this->sessionData[$key] ?? null);
        $session->method('__call')->willReturnCallback(function (string $method, array $arguments) use ($session) {
            if ($method === 'setData') {
                $this->sessionData[$arguments[0]] = $arguments[1];
            }

            return $session;
        });

        $filterStateFactory = $this->createStub(FilterStateFactory::class);
        $filterStateFactory->method('create')->willReturnCallback(
            fn (string $field, $value, string $conditionType) => new FilterState($field, $value, $conditionType)
        );

        return new State($session, $filterStateFactory, $bookmarkLoader, 'ns');
    }
}
