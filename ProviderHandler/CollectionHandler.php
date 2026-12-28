<?php
declare(strict_types=1);

namespace Loki\AdminComponents\ProviderHandler;

use Loki\AdminComponents\Grid\Column\ColumnFactory;
use Loki\AdminComponents\Util\AbstractEntityColumnLoader;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\DB\Select;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb as AbstractResourceModel;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Loki\AdminComponents\Grid\State as GridState;

class CollectionHandler implements ProviderHandlerInterface
{
    public function __construct(
        private ObjectManagerInterface $objectManager,
        private AbstractEntityColumnLoader $abstractEntityColumnLoader,
        private DbHelper $dbHelper,
        private MessageManagerInterface $messageManager,
        private LoggerInterface $logger,
    ) {
    }

    public function match(object $provider): bool
    {
        return $provider instanceof AbstractDb;
    }

    public function getItem(object $provider, int|string $identifier): DataObject
    {
        if (false === $provider instanceof AbstractDb) {
            throw new RuntimeException('Provider is not an instance of '.AbstractDb::class);
        }

        $idFieldName = $provider->getResource()->getIdFieldName();
        $provider->addFieldToFilter($idFieldName, $identifier);
        $provider->setPageSize(1);
        $provider->setCurPage(1);

        return $provider->getFirstItem();
    }

    public function createItem(object $provider, object|null $factory): DataObject
    {
        if (false === $provider instanceof AbstractDb) {
            throw new RuntimeException('Provider is not an instance of '.AbstractDb::class);
        }

        $modelName = $provider->getModelName();
        if (empty($modelName)) {
            throw new RuntimeException('No model-name found in collection');
        }

        return $this->objectManager->create($modelName);
    }

    public function getItems(object $provider, GridState $gridState): array
    {
        if (false === $provider instanceof AbstractDb) {
            throw new RuntimeException('Provider is not an instance of '.AbstractDb::class);
        }

        $provider->setPageSize($gridState->getLimit());
        $provider->setCurPage($gridState->getPage());

        $sortField = $gridState->getSortBy();
        $sortDirection = $gridState->getSortDirection();
        if (!empty($sortField)) {
            $provider->setOrder($sortField, $sortDirection);
        } else {
            $this->applyDefaultSortOrder($provider);
        }

        $search = $gridState->getSearch();
        if (!empty($search)) {
            $searchFields = [];
            $searchConditions = [];
            foreach ($gridState->getSearchableFields() as $searchableField) {
                $searchFields[] = $searchableField;
                $searchConditions[] = ['like' => $this->dbHelper->escapeLikeValue($search, ['position' => 'any'])];
            }

            $provider->addFieldToFilter($searchFields, $searchConditions);
        }

        foreach ($gridState->getFilters() as $gridFilter) {
            // @todo: Make this extensible

            if ($gridFilter->getConditionType() === 'eq') {
                $provider->addFieldToFilter($gridFilter->getField(), $gridFilter->getValue());
                continue;
            }

            $provider->addFieldToFilter($gridFilter->getField(), [
                $gridFilter->getConditionType() => $gridFilter->getValue(),
            ]);
        }

        try {
            $gridState->setTotalItems($provider->getSize());

            return $provider->getItems();
        } catch (Throwable $exception) {
            $this->logger->error($exception);
            $gridState->resetTransientState();
            $this->messageManager->addErrorMessage(
                __('The items could not be loaded, so the search and filters have been reset.')
            );

            return [];
        }
    }

    private function applyDefaultSortOrder(AbstractDb $provider): void
    {
        $idFieldName = $this->getIdFieldName($provider);
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $idFieldName)) {
            return;
        }

        $mainTableAlias = $provider instanceof AbstractCollection ? '' : $this->getMainTableAlias($provider);
        if (!empty($mainTableAlias)) {
            $idFieldName = $mainTableAlias.'.'.$idFieldName;
        }

        $provider->setOrder($idFieldName, AbstractDb::SORT_ORDER_DESC);
    }

    private function getIdFieldName(AbstractDb $provider): string
    {
        $idFieldName = (string)$provider->getIdFieldName();
        if (!empty($idFieldName)) {
            return $idFieldName;
        }

        try {
            $resource = $provider->getResource();
        } catch (Throwable) {
            return '';
        }

        if (is_object($resource) && method_exists($resource, 'getIdFieldName')) {
            return (string)$resource->getIdFieldName();
        }

        return '';
    }

    private function getMainTableAlias(AbstractDb $provider): string
    {
        $select = $provider->getSelect();
        if (null === $select) {
            return '';
        }

        foreach ($select->getPart(Select::FROM) as $tableAlias => $tableMetadata) {
            if (($tableMetadata['joinType'] ?? '') === Select::FROM && is_string($tableAlias)) {
                return preg_match('/^[A-Za-z0-9_]+$/D', $tableAlias) ? $tableAlias : '';
            }
        }

        return '';
    }

    public function saveItem(object $provider, DataObject $item)
    {
        /** @var AbstractModel $item */
        $resourceModel = $this->getResourceModel($provider);
        $resourceModel->save($item);
    }

    public function deleteItem(object $provider, DataObject $item)
    {
        /** @var AbstractModel $item */
        $resourceModel = $this->getResourceModel($provider);
        $resourceModel->delete($item);
    }

    public function duplicateItem(object $provider, DataObject $item)
    {
        /** @var AbstractDb $provider */
        /** @var AbstractModel $item */
        /** @var AbstractModel $newItem */
        $resourceModel = $this->getResourceModel($provider);
        $newItem = $this->createItem($provider, null);
        $data = $item->getData();
        unset($data[$resourceModel->getIdFieldName()]);
        $newItem->setData($data);
        $resourceModel->save($newItem);
    }

    public function getColumns(object $provider): array
    {
        if (false === $provider instanceof AbstractDb) {
            return [];
        }

        if ($provider instanceof AbstractCollection) {
            return $this->abstractEntityColumnLoader->getColumns($provider->getEntity());
        }

        return [];
    }

    public function getModelClass(object $provider): bool|string
    {
        /** @var AbstractDb $provider */
        return $provider->getItemObjectClass();
    }

    public function getResourceModelClass(object $provider): bool|string
    {
        /** @var AbstractDb $provider */
        return get_class($provider->getResource());
    }

    public function getResourceModel(object $provider): AbstractResourceModel
    {
        return $this->objectManager->get($this->getResourceModelClass($provider));
    }
}
