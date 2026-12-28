<?php
declare(strict_types=1);

namespace Loki\AdminComponents\ProviderHandler;

use Exception;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\FilterFactory;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\FilterGroupBuilder;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\Manager as MessageManager;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb as AbstractResourceModel;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\ObjectManagerInterface;
use ReflectionClass;
use ReflectionParameter;
use RuntimeException;
use Throwable;
use Loki\AdminComponents\Grid\State as GridState;

class RepositoryHandler implements ProviderHandlerInterface
{
    public function __construct(
        private FilterFactory $filterFactory,
        private FilterBuilder $filterBuilder,
        private FilterGroupBuilder $filterGroupBuilder,
        private SearchCriteriaBuilder $searchCriteriaBuilder,
        private SortOrderFactory $sortOrderFactory,
        private ObjectManagerInterface $objectManager,
        private MessageManager $messageManager,
        private DbHelper $dbHelper,
    ) {
    }

    public function match(object $provider): bool
    {
        return str_ends_with(get_class($provider), 'Repository')
            || str_ends_with(get_class($provider), 'Repository\Interceptor');
    }

    public function getItems(object $provider, GridState $gridState): array
    {
        if (false === method_exists($provider, 'getList')) {
            throw new RuntimeException('Repository "getList" is not available.');
        }

        try {
            $searchResults = $provider->getList($this->buildSearchCriteria($provider, $gridState));
            $gridState->setTotalItems($searchResults->getTotalCount());
        } catch (Exception $e) {
            $gridState->resetTransientState();
            $this->messageManager->addErrorMessage($e->getMessage());
            return [];
        }

        return $searchResults->getItems();
    }

    public function getItem(object $provider, int|string $identifier): DataObject
    {
        if (empty($identifier)) {
            throw new RuntimeException('Empty identifier');
        }

        try {
            if (method_exists($provider, 'getById')) {
                return call_user_func([$provider, 'getById'], $identifier);
            }

            if (method_exists($provider, 'get')) {
                return call_user_func([$provider, 'get'], $identifier);
            }
        } catch (NoSuchEntityException $e) {
            throw new RuntimeException('Repository call failed for identifier "'.$identifier.'": '.$e->getMessage());
        }

        throw new RuntimeException('Repository has no load-method we know of.');
    }

    public function createItem(object $provider, object|null $factory): DataObject
    {
        if (method_exists($provider, 'create')) {
            return call_user_func([$provider, 'create']);
        }

        if (is_object($factory) && method_exists($factory, 'create')) {
            return call_user_func([$factory, 'create']);
        }

        $modelClass = $this->getModelClass($provider);
        if (!empty($modelClass)) {
            return $this->objectManager->create($modelClass);
        }

        throw new RuntimeException('Repository has no create-method we know of.');
    }

    public function saveItem(object $provider, DataObject $item): void
    {
        if (method_exists($provider, 'save')) {
            call_user_func([$provider, 'save'], $item);

            return;
        }

        throw new RuntimeException('Repository has no save-method we know of.');
    }

    public function deleteItem(object $provider, DataObject $item): void
    {
        if (method_exists($provider, 'delete')) {
            call_user_func([$provider, 'delete'], $item);

            return;
        }

        throw new RuntimeException('Repository has no delete-method we know of.');
    }

    public function duplicateItem(object $provider, DataObject $item): void
    {
        if (method_exists($provider, 'duplicate')) {
            call_user_func([$provider, 'duplicate'], $item);

            return;
        }

        throw new RuntimeException('Repository has no duplicate-method we know of.');
    }

    public function getColumns(object $provider): array
    {
        return [];
    }

    private function buildSearchCriteria(object $provider, GridState $gridState): SearchCriteria
    {
        $this->searchCriteriaBuilder->setPageSize($gridState->getLimit());
        $this->searchCriteriaBuilder->setCurrentPage($gridState->getPage());

        $sortField = $gridState->getSortBy();
        $sortDirection = $gridState->getSortDirection();
        if (empty($sortField)) {
            $sortField = $this->getDefaultSortField($provider);
            $sortDirection = SortOrder::SORT_DESC;
        }

        if (!empty($sortField)) {
            /** @var SortOrder $sortOrder */
            $sortOrder = $this->sortOrderFactory->create([]);
            $sortOrder->setField($sortField);
            $sortOrder->setDirection($sortDirection);
            $this->searchCriteriaBuilder->setSortOrders([$sortOrder]);
        }

        $filterGroups = $this->getFilterGroups($gridState);
        if (!empty($filterGroups)) {
            $this->searchCriteriaBuilder->setFilterGroups($this->getFilterGroups($gridState));
        }

        return $this->searchCriteriaBuilder->create();
    }

    private function getDefaultSortField(object $provider): string
    {
        try {
            $modelClass = $this->getModelClass($provider);
            if (empty($modelClass)) {
                return '';
            }

            $model = $this->objectManager->create($modelClass);
        } catch (Throwable) {
            return '';
        }

        if (false === $model instanceof AbstractModel || empty($model->getResourceName())) {
            return '';
        }

        $idFieldName = (string)$model->getIdFieldName();
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $idFieldName)) {
            return '';
        }

        return $idFieldName;
    }

    private function getFilterGroups(GridState $gridState): array
    {
        $filterGroups = [];

        $searchFilterGroup = $this->getSearchFilterGroup($gridState);
        if ($searchFilterGroup) {
            $filterGroups[] = $searchFilterGroup;
        }

        foreach ($gridState->getFilters() as $filterState) {
            $filter = $this->createFilterFromFilterState($filterState);
            $filterGroups[] = $this->filterGroupBuilder->setFilters([$filter])->create();

        }

        return $filterGroups;
    }

    private function createFilterFromFilterState(GridState\FilterState $filterState): Filter
    {
        $conditionType = $filterState->getConditionType();

        $this->filterBuilder
            ->setField($filterState->getField())
            ->setConditionType($conditionType)
        ;

        $value = $filterState->getValue();

        // @todo: Make this extensible

        if ($conditionType === 'like') {
            return $this->filterBuilder
                ->setValue($this->dbHelper->escapeLikeValue((string)$value, ['position' => 'any']))
                ->create();
        }

        if ($conditionType === 'in') {
            return $this->filterBuilder
                ->setValue([$value])
                ->create();
        }

        return $this->filterBuilder
            ->setValue([$value])
            ->create();
    }

    private function getSearchFilterGroup(GridState $gridState): ?FilterGroup
    {
        $search = $gridState->getSearch();
        if (empty($search)) {
            return null;
        }

        $filters = [];
        foreach ($gridState->getSearchableFields() as $searchableField) {
            $filter = $this->filterFactory->create();
            $filter->setField($searchableField);
            $filter->setValue($this->dbHelper->escapeLikeValue($search, ['position' => 'any']));
            $filter->setConditionType('like');
            $filters[] = $filter;
        }

        return $this->filterGroupBuilder->setFilters($filters)->create();
    }

    public function getModelClass(object $provider): bool|string
    {
        $providerReflection = new ReflectionClass($provider);
        $methodReflection = $providerReflection->getMethod('save');

        /** @var ReflectionParameter $parameter */
        $parameters = $methodReflection->getParameters();
        if (empty($parameters)) {
            return false;
        }

        $parameter = array_shift($parameters);
        return $parameter->getType()->getName();
    }

    public function getResourceModelClass(object $provider): bool|string
    {
        return false;
    }

    public function getResourceModel(object $provider): ?AbstractResourceModel
    {
        return $this->objectManager->get($this->getResourceModelClass($provider));
    }
}
