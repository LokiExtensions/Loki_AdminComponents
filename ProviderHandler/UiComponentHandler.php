<?php declare(strict_types=1);

namespace Loki\AdminComponents\ProviderHandler;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Column\ColumnFactory;
use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Loki\AdminComponents\UiComponent\ListingLoader;
use Loki\AdminComponents\UiComponent\MuiParamsBuilder;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Loads grid items through a UI component listing (its data provider, filters, sorting, paging and the
 * prepareDataSource() of its columns), so that a Loki grid shows the same data as the core UI grid
 */
class UiComponentHandler implements ProviderHandlerInterface
{
    public function __construct(
        private readonly ListingLoader $listingLoader,
        private readonly ListingDefinitionProvider $listingDefinitionProvider,
        private readonly MuiParamsBuilder $muiParamsBuilder,
        private readonly ColumnFactory $columnFactory,
        private readonly DataObjectFactory $dataObjectFactory,
        private readonly FilterBuilder $filterBuilder,
        private readonly AuthorizationInterface $authorization,
        private readonly MessageManagerInterface $messageManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function match(object $provider): bool
    {
        return $provider instanceof UiComponentProvider;
    }

    public function getDefinition(object $provider): ListingDefinition
    {
        $provider = $this->getProvider($provider);
        return $this->listingDefinitionProvider->get($provider->getNamespace(), $provider->getRouteBase());
    }

    public function getItem(object $provider, int|string $identifier): DataObject
    {
        $definition = $this->getDefinition($provider);
        if (false === $this->isAllowed($definition)) {
            return $this->dataObjectFactory->create();
        }

        $routeBase = $this->getProvider($provider)->getRouteBase();
        $requestParams = $this->getProvider($provider)->getParams();
        $listing = $this->listingLoader->load($definition->getNamespace(), [
            'paging' => ['pageSize' => 1, 'current' => 1],
            'loki_item' => (string)$identifier,
        ], $routeBase, $requestParams);

        $listing->getContext()->getDataProvider()->addFilter(
            $this->filterBuilder
                ->setField($definition->getPrimaryFieldName())
                ->setValue((string)$identifier)
                ->setConditionType('eq')
                ->create()
        );

        $items = $this->listingLoader->getDataSourceData($listing, $routeBase, $requestParams)['items'] ?? [];
        $item = is_array($items) ? reset($items) : false;

        return $this->createDataObject(is_array($item) ? $item : [], $definition);
    }

    public function createItem(object $provider, object|null $factory): DataObject
    {
        return $this->dataObjectFactory->create();
    }

    public function getItems(object $provider, GridState $gridState): array
    {
        $definition = $this->getDefinition($provider);
        if (false === $this->isAllowed($definition)) {
            return [];
        }

        try {
            $routeBase = $this->getProvider($provider)->getRouteBase();
            $requestParams = $this->getProvider($provider)->getParams();
            $params = $this->muiParamsBuilder->build($gridState, $definition);
            $listing = $this->listingLoader->load($definition->getNamespace(), $params, $routeBase, $requestParams);
            $data = $this->listingLoader->getDataSourceData($listing, $routeBase, $requestParams);
        } catch (Throwable $exception) {
            $this->logger->error($exception);
            $gridState->resetTransientState();
            $this->messageManager->addErrorMessage(
                __('The items could not be loaded, so the search and filters have been reset.')
            );
            return [];
        }

        $gridState->setTotalItems((int)($data['totalRecords'] ?? 0));

        $items = [];
        foreach ((array)($data['items'] ?? []) as $itemData) {
            if (is_array($itemData)) {
                $items[] = $this->createDataObject($itemData, $definition);
            }
        }

        return $items;
    }

    public function saveItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component grid are saved by the core controllers'));
    }

    public function deleteItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component grid are deleted by the core controllers'));
    }

    public function duplicateItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component grid can not be duplicated'));
    }

    /**
     * @return Column[]
     */
    public function getColumns(object $provider): array
    {
        $columns = [];
        foreach ($this->getDefinition($provider)->getColumns() as $columnName => $columnData) {
            $columns[$columnName] = $this->columnFactory->create($columnData);
        }

        return $columns;
    }

    public function getModelClass(object $provider): bool|string
    {
        return false;
    }

    public function getResourceModelClass(object $provider): bool|string
    {
        return false;
    }

    public function getPrimaryKey(object $provider): string
    {
        return $this->getDefinition($provider)->getIndexField();
    }

    private function createDataObject(array $data, ListingDefinition $definition): DataObject
    {
        $data = $this->normalizeData($data);
        $indexField = $definition->getIndexField();
        if (!array_key_exists('id', $data) && $indexField !== '' && isset($data[$indexField])) {
            $data['id'] = $data[$indexField];
        }

        return $this->dataObjectFactory->create(['data' => $data]);
    }

    /**
     * Turns objects like phrases into strings, like the JSON response of mui/index/render does
     */
    private function normalizeData(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->normalizeData($value);
                continue;
            }

            if ($value instanceof \Stringable) {
                $data[$key] = (string)$value;
            }
        }

        return $data;
    }

    private function isAllowed(ListingDefinition $definition): bool
    {
        $aclResource = $definition->getAclResource();
        return $aclResource === '' || $this->authorization->isAllowed($aclResource);
    }

    private function getProvider(object $provider): UiComponentProvider
    {
        if (false === $provider instanceof UiComponentProvider) {
            throw new RuntimeException('Provider is not an instance of '.UiComponentProvider::class);
        }

        return $provider;
    }
}
