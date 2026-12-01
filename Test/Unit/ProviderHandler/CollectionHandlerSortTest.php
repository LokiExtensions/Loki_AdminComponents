<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ProviderHandler;

use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\ProviderHandler\CollectionHandler;
use Loki\AdminComponents\Util\AbstractEntityColumnLoader;
use Magento\Eav\Model\Entity\Collection\AbstractCollection as EavCollection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\DB\Select;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb as AbstractResourceModel;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CollectionHandlerSortTest extends TestCase
{
    public function testExplicitSortIsUsed(): void
    {
        $collection = $this->getCollection('entity_id', ['main_table' => 'from']);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('increment_id', AbstractDb::SORT_ORDER_ASC);

        $this->getHandler()->getItems($collection, $this->getGridState('increment_id', AbstractDb::SORT_ORDER_ASC));
    }

    public function testDefaultSortIsPrimaryKeyDescending(): void
    {
        $collection = $this->getCollection('entity_id', ['main_table' => 'from', 'sales' => 'inner join']);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('main_table.entity_id', AbstractDb::SORT_ORDER_DESC);

        $this->getHandler()->getItems($collection, $this->getGridState('', AbstractDb::SORT_ORDER_ASC));
    }

    public function testDefaultSortForEavCollectionUsesBareAttributeCode(): void
    {
        $collection = $this->getCollection('entity_id', ['e' => 'from'], EavCollection::class);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('entity_id', AbstractDb::SORT_ORDER_DESC);

        $this->getHandler()->getItems($collection, $this->getGridState('', ''));
    }

    public function testDefaultSortWithoutTableAlias(): void
    {
        $collection = $this->getCollection('entity_id', []);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('entity_id', AbstractDb::SORT_ORDER_DESC);

        $this->getHandler()->getItems($collection, $this->getGridState('', ''));
    }

    public function testDefaultSortFallsBackToResourceIdField(): void
    {
        $resource = $this->createStub(AbstractResourceModel::class);
        $resource->method('getIdFieldName')->willReturn('block_id');

        $collection = $this->getCollection(null, ['main_table' => 'from']);
        $collection->method('getResource')->willReturn($resource);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('main_table.block_id', AbstractDb::SORT_ORDER_DESC);

        $this->getHandler()->getItems($collection, $this->getGridState('', ''));
    }

    #[DataProvider('getInvalidIdFieldNames')]
    public function testNoDefaultSortWithoutValidIdField(?string $idFieldName): void
    {
        $collection = $this->getCollection($idFieldName, ['main_table' => 'from']);
        $collection->method('getResource')->willReturn(new \stdClass());
        $collection->expects($this->never())->method('setOrder');

        $this->getHandler()->getItems($collection, $this->getGridState('', ''));
    }

    public static function getInvalidIdFieldNames(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'expression' => ['(SELECT 1)'],
            'qualified' => ['main_table.entity_id'],
            'space' => ['entity_id DESC'],
            'newline' => ["entity_id\n"],
        ];
    }

    private function getCollection(
        ?string $idFieldName,
        array $fromParts,
        string $collectionClass = AbstractDb::class
    ): AbstractDb&MockObject {
        $from = [];
        foreach ($fromParts as $alias => $joinType) {
            $from[$alias] = ['joinType' => $joinType];
        }

        $select = $this->createStub(Select::class);
        $select->method('getPart')->willReturn($from);

        $collection = $this->createMock($collectionClass);
        $collection->method('getIdFieldName')->willReturn($idFieldName);
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getSize')->willReturn(0);
        $collection->method('getItems')->willReturn([]);

        return $collection;
    }

    private function getGridState(string $sortBy, string $sortDirection): GridState
    {
        $gridState = $this->createStub(GridState::class);
        $gridState->method('getLimit')->willReturn(20);
        $gridState->method('getPage')->willReturn(1);
        $gridState->method('getSortBy')->willReturn($sortBy);
        $gridState->method('getSortDirection')->willReturn($sortDirection);
        $gridState->method('getSearch')->willReturn('');
        $gridState->method('getFilters')->willReturn([]);

        return $gridState;
    }

    private function getHandler(): CollectionHandler
    {
        return new CollectionHandler(
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(AbstractEntityColumnLoader::class),
            $this->createPartialMock(DbHelper::class, []),
            $this->createStub(MessageManagerInterface::class),
            $this->createStub(LoggerInterface::class)
        );
    }
}
