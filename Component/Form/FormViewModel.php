<?php declare(strict_types=1);

namespace Loki\AdminComponents\Component\Form;

use Loki\AdminComponents\Form\Fieldset\FieldsetsResolver;
use Loki\AdminComponents\Form\Item\ItemResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Form\Field\FieldsResolver;
use Loki\AdminComponents\Form\Field\FieldType\Switcher;
use Loki\AdminComponents\Form\Fieldset\Fieldset;
use Loki\AdminComponents\Form\Fieldset\FieldsetFactory;
use Loki\AdminComponents\Ui\Button\Button;
use Loki\AdminComponents\Ui\Button\ButtonFactory;
use Loki\Components\Component\ComponentViewModel;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\UiComponent\ParamResolver;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlFactory;

/**
 * @method FormRepository getRepository()
 * @method FormContext getContext()
 */
class FormViewModel extends ComponentViewModel
{
    public function __construct(
        protected UrlFactory $urlFactory,
        protected ButtonFactory $buttonFactory,
        protected ObjectManagerInterface $objectManager,
        protected FieldFactory $fieldFactory,
        protected FieldsetFactory $fieldsetFactory,
        protected RequestInterface $request,
        protected FieldsetsResolver $fieldsetsResolver,
        protected FieldsResolver $fieldsResolver,
        protected ButtonsResolver $buttonsResolver,
        protected ItemResolver $itemResolver,
        protected array $itemFilters = [],
    ) {
    }

    public function getJsComponentName(): ?string
    {
        if ($this->isUiForm()) {
            return 'LokiAdminUiFormComponent';
        }

        return 'LokiAdminFormComponent';
    }

    private function toSwitchValue(mixed $value, mixed $valueMap): bool
    {
        if (is_array($valueMap) && isset($valueMap['true'])) {
            return (string)$value === (string)$valueMap['true'];
        }

        return (bool)$value;
    }

    /**
     * @param Fieldset[] $fieldsets
     * @return object Open state by fieldset code
     */
    private function getOpenFieldsets(array $fieldsets): object
    {
        $openFieldsets = [];
        foreach ($fieldsets as $code => $fieldset) {
            $openFieldsets[(string)$code] = $fieldset->isOpened();
        }

        return (object)$openFieldsets;
    }

    public function isUiForm(): bool
    {
        return (string)$this->getBlock()->getData('ui_component') !== '';
    }

    /**
     * @return array Data for posting the form to the core controller of a UI component form
     */
    public function getUiFormJsData(): array
    {
        if (false === $this->isUiForm()) {
            return [];
        }

        $repository = $this->getRepository();
        $definition = $repository->getUiFormHandler()->getDefinition($repository->getProvider());
        $valueMaps = [];
        $dateFormats = [];
        foreach ($definition->getFields() as $code => $field) {
            if (isset($field['value_map'])) {
                $valueMaps[$code] = $field['value_map'];
            }

            if (isset($field['date_format'])) {
                $dateFormats[$code] = $field['date_format'];
            }
        }

        $item = $this->itemResolver->resolve($repository, $this->getBlock());
        $extraData = $item instanceof DataObject ? $item->getData(UiFormHandler::EXTRA_DATA_KEY) : [];
        $extraData = array_merge(
            is_array($extraData) ? $extraData : [],
            $this->getParamResolver()->resolve((array)$this->getBlock()->getData('ui_post_params'))
        );

        return [
            'uiExtraData' => (object)(is_array($extraData) ? $extraData : []),
            'uiAjaxSave' => $definition->isAjaxSave(),
            'submitUrl' => $definition->getSubmitUrl(),
            'uiPostNames' => $definition->getPostNames(),
            'uiUseDefaultNames' => (object)$definition->getUseDefaultNames(),
            'useDefault' => (object)$definition->getUseDefaultStates(),
            'uiValueMaps' => (object)$valueMaps,
            'uiDateFormats' => (object)$dateFormats,
        ];
    }

    public function getJsData(): array
    {
        return [
            ...parent::getJsData(),
            'aclResource' => $this->getAclResource(),
            ...$this->getItemData(),
            'indexUrl' => $this->getIndexUrl(),
            ...$this->getUiFormJsData(),
        ];
    }

    private function getItemData(): array
    {
        $item = $this->itemResolver->resolve(
            $this->getRepository(),
            $this->getBlock()
        );

        if (false === $item instanceof DataObject) {
            return ['item' => [], 'dependentFieldVisibility' => [], 'openFieldsets' => (object)[]];
        }

        $fieldsets = $this->getFieldsets();
        $fields = $this->getFieldsFromFieldsets($fieldsets);
        $itemData = array_intersect_key($item->getData(), array_flip($this->getItemDataKeys($fields)));
        $dependentFieldVisibility = [];
        foreach ($fields as $code => $field) {
            if (array_key_exists($code, $itemData) && $field->getData('field_type') instanceof Switcher) {
                $itemData[$code] = $this->toSwitchValue($itemData[$code], $field->getData('value_map'));
            }

            $condition = $field->getVisibilityCondition();
            if ($condition !== null && !array_key_exists($condition['propertyName'], $itemData)) {
                $dependentFieldVisibility[$code] = $field->isApplicable($item);
            }
        }

        return [
            'item' => $itemData,
            'dependentFieldVisibility' => $dependentFieldVisibility,
            'openFieldsets' => $this->getOpenFieldsets($fieldsets),
        ];
    }

    /**
     * @return string[]
     */
    private function getItemDataKeys(array $fields): array
    {
        $itemDataKeys = array_map('strval', array_keys($fields));
        $itemDataKeys[] = $this->getRepository()->getPrimaryKey();

        foreach ((array)$this->getBlock()->getAdditionalItemData() as $additionalItemDataKey) {
            if (is_string($additionalItemDataKey) && $additionalItemDataKey !== '') {
                $itemDataKeys[] = $additionalItemDataKey;
            }
        }

        return array_values(array_unique($itemDataKeys));
    }

    public function getItemValue(string $propertyName): mixed
    {
        $item = $this->itemResolver->resolve(
            $this->getRepository(),
            $this->getBlock()
        );

        if (false === $item instanceof DataObject) {
            return null;
        }

        return $item->getData($propertyName);
    }

    public function getIndexUrl(): string
    {
        $params = (array)$this->getBlock()->getData('index_url_params');
        if (!empty($params)) {
            $params = $this->getParamResolver()->resolve($params);
        }

        return $this->urlFactory->create()->getUrl($this->getIndexUri(), $params);
    }

    private function getParamResolver(): ParamResolver
    {
        return $this->objectManager->get(ParamResolver::class);
    }

    /**
     * @return Button[]
     */
    public function getButtons(): array
    {
        return $this->buttonsResolver->resolve(
            $this->getRepository(),
        );
    }

    /**
     * @return Fieldset[]
     */
    public function getFieldsets(): array
    {
        return $this->fieldsetsResolver->resolve(
            $this->getRepository(),
            $this->getBlock(),
        );
    }

    /**
     * @return Field[]
     * @throws LocalizedException
     * @deprecated Use getFieldsets() instead
     */
    public function getFields(): array
    {
        return $this->getFieldsFromFieldsets($this->getFieldsets());
    }

    /**
     * @param Fieldset[] $fieldsets
     * @return Field[]
     */
    private function getFieldsFromFieldsets(array $fieldsets): array
    {
        $fields = [];
        foreach ($fieldsets as $fieldset) {
            foreach ($fieldset->getFields() as $field) {
                $fields[$field->getCode()] = $field;
            }
        }

        return $fields;
    }

    public function getAclResource(): string
    {
        return (string)$this->getBlock()->getAclResource();
    }

    private function getIndexUri(): string
    {
        $indexUrl = $this->getBlock()->getIndexUrl();
        if (!empty($indexUrl)) {
            return $indexUrl;
        }


        $currentUri = (string)$this->request->getParam('currentUri');
        if (!empty($currentUri)) {
            $currentUriParts = explode('_', $currentUri);

            return $currentUriParts[0].'/'.$currentUriParts[1].'/index';
        }

        return '*/*/index';
    }
}
