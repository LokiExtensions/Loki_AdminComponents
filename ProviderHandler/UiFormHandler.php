<?php declare(strict_types=1);

namespace Loki\AdminComponents\ProviderHandler;

use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\UiComponent\FormDefinition;
use Loki\AdminComponents\UiComponent\FormDefinitionProvider;
use Loki\AdminComponents\UiComponent\UiFormProvider;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * Loads a form item through a UI component form (its data provider and field defaults). Saving and deleting is
 * done by posting to the core controllers of that form.
 */
class UiFormHandler implements ProviderHandlerInterface
{
    public const EXTRA_DATA_KEY = '_ui_extra_data';

    public function __construct(
        private readonly FormDefinitionProvider $formDefinitionProvider,
        private readonly DataObjectFactory $dataObjectFactory,
    ) {
    }

    public function match(object $provider): bool
    {
        return $provider instanceof UiFormProvider;
    }

    public function getDefinition(object $provider): FormDefinition
    {
        $provider = $this->getProvider($provider);
        return $this->formDefinitionProvider->get($provider->getNamespace(), $provider->getRouteBase())
            ->without($provider->getExcludedFieldsets(), $provider->getExcludedFields());
    }

    public function getItem(object $provider, int|string $identifier): DataObject
    {
        return $this->createItemFromData($provider, $identifier);
    }

    public function createItem(object $provider, object|null $factory): DataObject
    {
        return $this->createItemFromData($provider, null);
    }

    public function getItems(object $provider, GridState $gridState): array
    {
        return [];
    }

    public function saveItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component form are saved by the core controllers'));
    }

    public function deleteItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component form are deleted by the core controllers'));
    }

    public function duplicateItem(object $provider, DataObject $item)
    {
        throw new LocalizedException(__('Items of a UI component form are duplicated by the core controllers'));
    }

    public function getColumns(object $provider): array
    {
        return [];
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
        return $this->getDefinition($provider)->getPrimaryFieldName();
    }

    private function createItemFromData(object $provider, int|string|null $identifier): DataObject
    {
        $definition = $this->getDefinition($provider);
        $provider = $this->getProvider($provider);
        $data = $this->formDefinitionProvider->getData(
            $provider->getNamespace(),
            $identifier,
            $provider->getRouteBase()
        );

        $values = $definition->extractValues($data);
        $values[self::EXTRA_DATA_KEY] = $definition->extractExtraData($data);

        return $this->dataObjectFactory->create(['data' => $values]);
    }

    private function getProvider(object $provider): UiFormProvider
    {
        if (false === $provider instanceof UiFormProvider) {
            throw new RuntimeException('Provider is not an instance of '.UiFormProvider::class);
        }

        return $provider;
    }
}
