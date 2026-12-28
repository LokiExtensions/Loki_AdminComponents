<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ProviderHandler;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\ProviderHandler\RepositoryHandler;
use Loki\AdminComponents\Test\Unit\Stub\ReadOnlyGridState;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\FilterFactory;
use Magento\Framework\Api\Search\FilterGroupBuilder;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchResultsInterface;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderFactory;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\Message\Manager as MessageManager;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\ObjectManagerInterface;
use Loki\AdminComponents\Test\Unit\ProviderHandler\Stub\TestRepository;
use PHPUnit\Framework\TestCase;

class RepositoryHandlerSortTest extends TestCase
{
    use ReadOnlyGridState;

    private ?array $sortOrders = null;

    public function testExplicitSortIsUsed(): void
    {
        $this->getItems($this->getModel('entity_id', 'ResourceModel'), 'increment_id', SortOrder::SORT_ASC);

        $this->assertSortOrder('increment_id', SortOrder::SORT_ASC);
    }

    public function testDefaultSortIsPrimaryKeyDescending(): void
    {
        $this->getItems($this->getModel('entity_id', 'ResourceModel'), '', SortOrder::SORT_ASC);

        $this->assertSortOrder('entity_id', SortOrder::SORT_DESC);
    }

    public function testNoDefaultSortForModelWithoutResource(): void
    {
        $this->getItems($this->getModel('id', null), '', SortOrder::SORT_DESC);

        $this->assertNull($this->sortOrders);
    }

    public function testNoDefaultSortForInvalidIdField(): void
    {
        $this->getItems($this->getModel('(SELECT 1)', 'ResourceModel'), '', SortOrder::SORT_DESC);

        $this->assertNull($this->sortOrders);
    }

    public function testNoDefaultSortForNonModel(): void
    {
        $this->getItems(new \stdClass(), '', SortOrder::SORT_DESC);

        $this->assertNull($this->sortOrders);
    }

    public function testNoDefaultSortWhenModelCannotBeCreated(): void
    {
        $this->getItems(new \RuntimeException('Cannot instantiate interface'), '', SortOrder::SORT_DESC);

        $this->assertNull($this->sortOrders);
    }

    public function testFailingRepositoryResetsTransientStateWithoutSavingBookmarks(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');
        $gridState = $this->createReadOnlyGridState($bookmarkLoader);

        $builder = $this->createStub(SearchCriteriaBuilder::class);
        $builder->method('create')->willReturn(new SearchCriteria());
        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('Repository unavailable');
        $handler = new RepositoryHandler(
            $this->createStub(FilterFactory::class),
            $this->createStub(FilterBuilder::class),
            $this->createStub(FilterGroupBuilder::class),
            $builder,
            $this->createStub(SortOrderFactory::class),
            $this->createStub(ObjectManagerInterface::class),
            $messageManager,
            $this->createStub(DbHelper::class),
        );
        $provider = new class {
            public function getList(SearchCriteria $criteria): never
            {
                throw new \RuntimeException('Repository unavailable');
            }
        };

        $this->assertSame([], $handler->getItems($provider, $gridState));
        $this->assertSame('[]', $gridState->get('filters'));
    }

    private function assertSortOrder(string $field, string $direction): void
    {
        $this->assertIsArray($this->sortOrders);
        $this->assertCount(1, $this->sortOrders);
        $this->assertSame($field, $this->sortOrders[0]->getField());
        $this->assertSame($direction, $this->sortOrders[0]->getDirection());
    }

    private function getModel(string $idFieldName, ?string $resourceName): AbstractModel
    {
        $model = $this->createStub(AbstractModel::class);
        $model->method('getIdFieldName')->willReturn($idFieldName);
        $model->method('getResourceName')->willReturn($resourceName);

        return $model;
    }

    private function getItems(object $modelOrException, string $sortBy, string $sortDirection): void
    {
        $gridState = $this->createStub(GridState::class);
        $gridState->method('getLimit')->willReturn(20);
        $gridState->method('getPage')->willReturn(1);
        $gridState->method('getSortBy')->willReturn($sortBy);
        $gridState->method('getSortDirection')->willReturn($sortDirection);
        $gridState->method('getSearch')->willReturn('');
        $gridState->method('getFilters')->willReturn([]);

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        if ($modelOrException instanceof \Throwable) {
            $objectManager->method('create')->willThrowException($modelOrException);
        } else {
            $objectManager->method('create')->willReturn($modelOrException);
        }

        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('setSortOrders')->willReturnCallback(
            function (array $sortOrders) use (&$searchCriteriaBuilder) {
                $this->sortOrders = $sortOrders;
                return $searchCriteriaBuilder;
            }
        );
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteria::class));

        $sortOrderFactory = $this->createStub(SortOrderFactory::class);
        $sortOrderFactory->method('create')->willReturnCallback(fn () => new SortOrder());

        $handler = new RepositoryHandler(
            $this->createStub(FilterFactory::class),
            $this->createStub(FilterBuilder::class),
            $this->createStub(FilterGroupBuilder::class),
            $searchCriteriaBuilder,
            $sortOrderFactory,
            $objectManager,
            $this->createStub(MessageManager::class),
            $this->createStub(DbHelper::class),
        );

        $searchResults = $this->createStub(SearchResultsInterface::class);
        $searchResults->method('getItems')->willReturn([]);
        $searchResults->method('getTotalCount')->willReturn(0);

        $handler->getItems(new TestRepository($searchResults), $gridState);
    }
}
