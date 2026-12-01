<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\ProviderHandler;

use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\ProviderHandler\CollectionHandler;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\Grid\Collection as CreditmemoGridCollection;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection as OrderGridCollection;
use Magento\Sales\Model\ResourceModel\Order\Shipment\Grid\Collection as ShipmentGridCollection;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class CollectionHandlerDefaultSortTest extends TestCase
{
    #[DataProvider('getCollections')]
    public function testDefaultSortIsPrimaryKeyDescending(string $collectionClass, string $expectedOrder): void
    {
        $collection = $this->getItems($collectionClass, '', '');

        $this->assertSame([$expectedOrder], $this->getOrderParts($collection));
    }

    #[DataProvider('getCollections')]
    public function testExplicitSortOverridesDefaultSort(
        string $collectionClass,
        string $expectedDefaultOrder,
        string $expectedExplicitOrder
    ): void {
        $collection = $this->getItems($collectionClass, 'created_at', AbstractDb::SORT_ORDER_ASC);

        $this->assertSame([$expectedExplicitOrder], $this->getOrderParts($collection));
    }

    public static function getCollections(): array
    {
        return [
            'order grid' => [
                OrderGridCollection::class,
                'main_table.entity_id DESC',
                'main_table.created_at ASC',
            ],
            'invoice grid' => [
                'Magento\Sales\Model\ResourceModel\Order\Invoice\Grid\Collection',
                'main_table.entity_id DESC',
                'created_at ASC',
            ],
            'shipment grid' => [ShipmentGridCollection::class, 'main_table.entity_id DESC', 'created_at ASC'],
            'creditmemo grid' => [CreditmemoGridCollection::class, 'main_table.entity_id DESC', 'created_at ASC'],
            'product' => [ProductCollection::class, 'e.entity_id DESC', 'e.created_at ASC'],
        ];
    }

    private function getItems(string $collectionClass, string $sortBy, string $sortDirection): AbstractDb
    {
        $objectManager = Bootstrap::getObjectManager();

        /** @var AbstractDb $collection */
        $collection = $objectManager->create($collectionClass);

        /** @var GridState $gridState */
        $gridState = $objectManager->create(GridState::class, ['namespace' => uniqid('loki_test_sort_')]);
        $gridState->setSortBy($sortBy);
        $gridState->setSortDirection($sortDirection);

        $objectManager->get(CollectionHandler::class)->getItems($collection, $gridState);

        return $collection;
    }

    private function getOrderParts(AbstractDb $collection): array
    {
        $orderParts = [];
        foreach ($collection->getSelect()->getPart(Select::ORDER) as $orderPart) {
            $orderParts[] = is_array($orderPart) ? implode(' ', $orderPart) : (string)$orderPart;
        }

        return $orderParts;
    }
}
