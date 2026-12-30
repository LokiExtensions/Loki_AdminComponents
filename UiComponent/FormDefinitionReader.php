<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

/**
 * Reads the fieldsets, fields, buttons and submit URL of a prepared UI component form
 */
class FormDefinitionReader
{
    public const FIELD_TYPE_UNSUPPORTED = 'view';

    /**
     * @param array<string, string> $fieldTypes Loki field types by UI component form element
     * @param array<string, string> $fieldTypesByComponent Loki field types by the end of the JS component path of a
     *     field, which take precedence over the field types by form element
     */
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly OptionsNormalizer $optionsNormalizer,
        private readonly AuthorizationInterface $authorization,
        private readonly array $fieldTypes = [
            'input' => 'input',
            'hidden' => 'input',
            'email' => 'input',
            'textarea' => 'textarea',
            'select' => 'select',
            'multiselect' => 'multiselect',
            'checkbox' => 'switch',
            'date' => 'date',
            'wysiwyg' => 'editor',
        ],
        private readonly array $fieldTypesByComponent = [],
    ) {
    }

    public function read(UiComponentInterface $form): FormDefinition
    {
        $dataProvider = $this->getAuthorizedDataProvider($form);
        $dataProviderConfig = (array)$dataProvider->getConfigData();

        $fieldsets = [];
        $fields = [];
        $layout = $form->getData('layout');
        $isTabsLayout = is_array($layout) && ($layout['type'] ?? '') === 'tabs';
        $this->walk($form, '', 'base', $fieldsets, $fields, $isTabsLayout);
        $fields = $this->prepareDependentFields($fields);
        $fields = $this->resolveDisabledBy($fields);

        return new FormDefinition(
            (string)$form->getName(),
            primaryFieldName: (string)$dataProvider->getPrimaryFieldName(),
            requestFieldName: (string)$dataProvider->getRequestFieldName(),
            submitUrl: $this->getSubmitUrl($dataProviderConfig, $dataProvider),
            fieldsets: $fieldsets,
            fields: $fields,
            buttons: $this->readButtons($form),
            aclResource: (string)($dataProviderConfig['aclResource'] ?? ''),
            ajaxSave: !empty(((array)$form->getData('config'))['ajaxSave']),
            deleteConfirmationMessage: (string)(((array)$form->getData('config'))['deleteConfirmationMessage'] ?? ''),
        );
    }

    public function getAuthorizedDataProvider(UiComponentInterface $form): DataProviderInterface
    {
        $dataProvider = $form->getContext()->getDataProvider();
        $aclResource = (string)($dataProvider->getConfigData()['aclResource'] ?? '');
        if ($aclResource !== '' && !$this->authorization->isAllowed($aclResource)) {
            throw new AuthorizationException(__('You are not authorized to access this form.'));
        }

        return $dataProvider;
    }

    private function walk(
        UiComponentInterface $component,
        string $scope,
        string $fieldsetCode,
        array &$fieldsets,
        array &$fields,
        bool $isTabsLayout = false,
        string $modalTitle = ''
    ): void {
        foreach ($component->getChildComponents() as $child) {
            if ($child instanceof DataSource) {
                continue;
            }

            $config = (array)$child->getData('config');
            $componentType = $this->getComponentType($child, $config);
            if ($componentType === 'dynamicRows') {
                continue;
            }

            $dataScope = (string)($config['dataScope'] ?? '');
            if ($isTabsLayout && $child instanceof Fieldset && $dataScope === '') {
                // The tabs layout of a core form scopes every top-level fieldset by its name (data.<name>)
                $dataScope = (string)$child->getName();
            }

            $childScope = $this->joinScope($scope, $dataScope);

            if ($child instanceof Fieldset) {
                $code = (string)$child->getName();
                $fieldsets[$code] = [
                    'code' => $code,
                    'parent' => $fieldsetCode,
                    'label' => (string)($config['label'] ?? '') !== '' ? (string)$config['label'] : $modalTitle,
                    'sort_order' => (int)($config['sortOrder'] ?? count($fieldsets) * 10),
                    'visible' => !isset($config['visible']) || (bool)$config['visible'],
                    'collapsible' => !empty($config['collapsible']),
                    'opened' => empty($config['collapsible']) || !empty($config['opened']),
                ];
                $this->walk($child, $childScope, $code, $fieldsets, $fields);
                continue;
            }

            if ($child instanceof Field && ($config['formElement'] ?? '') === 'multiline') {
                $this->readMultilineField($child, $childScope, $fieldsetCode, $fields);
                continue;
            }

            if ($child instanceof Field) {
                $fieldScope = (string)($config['dataScope'] ?? '') !== ''
                    ? $childScope
                    : $this->joinScope($scope, (string)$child->getName());
                $field = $this->readField($child, $fieldScope, $fieldsetCode, count($fields));
                $fields[$field['code']] = $field;
                continue;
            }

            $childModalTitle = $componentType === 'modal' ? (string)($config['options']['title'] ?? '') : $modalTitle;
            $this->walk($child, $childScope, $fieldsetCode, $fieldsets, $fields, false, $childModalTitle);
        }
    }

    /**
     * A multiline field (like a street) becomes one field per line (street.0, street.1)
     */
    private function readMultilineField(
        UiComponentInterface $multiline,
        string $scope,
        string $fieldsetCode,
        array &$fields
    ): void {
        $config = (array)$multiline->getData('config');
        $lines = array_values(array_filter(
            $multiline->getChildComponents(),
            fn ($line) => $line instanceof Field
        ));
        usort($lines, fn ($a, $b) => (int)($a->getData('config')['sortOrder'] ?? 0) <=> (int)($b->getData('config')['sortOrder'] ?? 0));

        $sortOrder = isset($config['sortOrder']) && is_numeric($config['sortOrder']) ? (int)$config['sortOrder'] : count($fields);
        foreach ($lines as $index => $line) {
            $lineConfig = (array)$line->getData('config');
            $path = $scope.'.'.(string)($lineConfig['dataScope'] ?? $index);
            $field = $this->readField($line, $path, $fieldsetCode, count($fields));
            $field['label'] = $index === 0 ? (string)($config['label'] ?? '') : '';
            $field['sort_order'] = $sortOrder;
            $field['visible'] = !isset($config['visible']) || (bool)$config['visible'];
            $fields[$field['code']] = $field;
        }
    }

    private function readField(UiComponentInterface $field, string $path, string $fieldsetCode, int $index): array
    {
        $config = (array)$field->getData('config');
        $formElement = (string)($config['formElement'] ?? 'input');
        $validation = (array)($config['validation'] ?? []);
        $componentFieldType = $this->getComponentFieldType((string)($config['component'] ?? ''));
        $fieldType = $componentFieldType ?: ($this->fieldTypes[$formElement] ?? self::FIELD_TYPE_UNSUPPORTED);
        $hasService = !empty(((array)($config['service'] ?? []))['template']);

        $data = [
            'code' => str_replace('.', '__', $path),
            'name' => (string)$field->getName(),
            'path' => $path,
            'post_name' => $this->getPostName($path),
            'label' => (string)($config['label'] ?? ''),
            'description' => (string)($config['description'] ?? ''),
            'form_element' => $formElement,
            'field_type' => $fieldType,
            'fieldset' => $fieldsetCode,
            'sort_order' => isset($config['sortOrder']) && is_numeric($config['sortOrder'])
                ? (int)$config['sortOrder'] : $index,
            'visible' => (!isset($config['visible']) || (bool)$config['visible']) && $formElement !== 'hidden',
            'disabled' => !empty($config['disabled']) && !$hasService,
            'has_service' => $hasService,
            'use_default' => $hasService && !empty($config['disabled']),
            'use_default_name' => $hasService ? (string)$field->getName() : '',
            'scope_label' => (string)($config['scopeLabel'] ?? ''),
            'required' => !empty($validation['required-entry']),
            'notice' => (string)($config['notice'] ?? ''),
            'data_type' => (string)($config['dataType'] ?? ''),
            'supported' => $fieldType !== self::FIELD_TYPE_UNSUPPORTED,
        ];

        $disabledImport = (string)(((array)($config['imports'] ?? []))['disabled'] ?? '');
        if (preg_match('/index\s*=\s*([\w.-]+):checked/', $disabledImport, $matches) === 1) {
            $data['disabled_by_name'] = $matches[1];
        }

        $dateFormat = (string)($config['options']['dateFormat'] ?? '');
        if ($formElement === 'date' && $dateFormat !== '' && empty($config['options']['showsTime'])) {
            $data['date_format'] = $dateFormat;
        }

        if ($formElement === 'wysiwyg') {
            $data['editor_config'] = array_intersect_key($config, ['wysiwyg' => true, 'wysiwygConfigData' => true]);
        }

        if (array_key_exists('default', $config)) {
            $data['default'] = $config['default'];
        } elseif (array_key_exists('value', $config) && is_scalar($config['value'])) {
            $data['default'] = $config['value'];
        }

        if (isset($config['valueMap']) && is_array($config['valueMap'])) {
            $trueValue = $config['valueMap']['true'] ?? '1';
            $falseValue = $config['valueMap']['false'] ?? '0';
            $data['value_map'] = [
                'true' => is_bool($trueValue) ? ($trueValue ? 'true' : 'false') : (string)$trueValue,
                'false' => is_bool($falseValue) ? ($falseValue ? 'true' : 'false') : (string)$falseValue,
            ];
        }

        if ($componentFieldType === '' && in_array($formElement, ['select', 'multiselect'], true)) {
            $options = $this->optionsNormalizer->normalize($config['options'] ?? []);
            $emptyOption = !empty($config['caption']) ? (string)$config['caption'] : '';
            if ($formElement === 'select' && isset($options[0]) && $options[0]['value'] === '') {
                $emptyOption = trim($options[0]['label'], " \n\r\t\v\x00") !== '' ? $options[0]['label'] : ' ';
                array_shift($options);
            }

            $data['options'] = $options;
            $data['empty_option'] = $emptyOption;
        }

        $filterField = (string)($config['filterBy']['field'] ?? '');
        $filterTarget = (string)($config['filterBy']['target'] ?? '');
        if ($formElement === 'select' && $filterField !== '' && str_contains($filterTarget, '${ $.parentScope }')) {
            $parentScope = str_contains($path, '.') ? substr($path, 0, (int)strrpos($path, '.')) : '';
            $sourceField = substr($filterTarget, (int)strrpos($filterTarget, '.') + 1);
            $data['field_type'] = 'dependent_select';
            $data['filter_by'] = [
                'source' => str_replace('.', '__', ltrim($parentScope.'.'.$sourceField, '.')),
                'field' => $filterField,
            ];
            if (!empty($config['customEntry'])) {
                $data['custom_entry'] = str_replace('.', '__', ltrim($parentScope.'.'.$config['customEntry'], '.'));
            }
        }

        return $data;
    }

    private function getComponentFieldType(string $jsComponent): string
    {
        foreach ($this->fieldTypesByComponent as $suffix => $fieldType) {
            if ($jsComponent !== '' && str_ends_with($jsComponent, (string)$suffix)) {
                return $fieldType;
            }
        }

        return '';
    }

    /**
     * Dependent selects (like a region filtered by country) are required for the source values that require them
     * (like countries with is_region_required) and get a hidden field for their custom entry (like a region name)
     */
    /**
     * A core field that imports its disabled state from a checked field (like the price of a dynamic bundle) is
     * disabled by that field
     */
    private function resolveDisabledBy(array $fields): array
    {
        $codesByName = [];
        foreach ($fields as $code => $field) {
            $codesByName[(string)$field['name']] ??= (string)$code;
        }

        foreach ($fields as $code => $field) {
            $name = (string)($field['disabled_by_name'] ?? '');
            unset($fields[$code]['disabled_by_name']);
            if ($name !== '' && isset($codesByName[$name]) && $codesByName[$name] !== $code) {
                $fields[$code]['disabled_by'] = $codesByName[$name];
            }
        }

        return $fields;
    }

    private function prepareDependentFields(array $fields): array
    {
        foreach ($fields as $code => $field) {
            if (empty($field['filter_by'])) {
                continue;
            }

            $sourceOptions = (array)($fields[$field['filter_by']['source']]['options'] ?? []);
            $requiredValues = [];
            foreach ($sourceOptions as $sourceOption) {
                if (!empty($sourceOption['is_region_required'])) {
                    $requiredValues[] = (string)$sourceOption['value'];
                }
            }

            $fields[$code]['filter_by']['required_values'] = $requiredValues;
            $fields[$code]['required'] = false;

            $customEntry = (string)($field['custom_entry'] ?? '');
            if ($customEntry !== '' && false === isset($fields[$customEntry])) {
                $path = str_replace('__', '.', $customEntry);
                $fields[$customEntry] = [
                    'code' => $customEntry,
                    'name' => $customEntry,
                    'path' => $path,
                    'post_name' => $this->getPostName($path),
                    'label' => '',
                    'form_element' => 'input',
                    'field_type' => 'input',
                    'fieldset' => $field['fieldset'],
                    'sort_order' => $field['sort_order'],
                    'visible' => false,
                    'disabled' => false,
                    'required' => false,
                    'notice' => '',
                    'data_type' => 'text',
                    'supported' => true,
                ];
            }
        }

        return $fields;
    }

    private function readButtons(UiComponentInterface $form): array
    {
        $buttons = [];
        foreach ((array)$form->getData('buttons') as $name => $button) {
            if (is_string($button) && class_exists($button)) {
                $buttonProvider = $this->objectManager->get($button);
                $button = $buttonProvider instanceof ButtonProviderInterface ? $buttonProvider->getButtonData() : [];
            }

            if (!is_array($button) || empty($button['label'])) {
                continue;
            }

            $aclResource = $button['aclResource'] ?? '';
            if (is_string($aclResource) && $aclResource !== '' && !$this->authorization->isAllowed($aclResource)) {
                continue;
            }

            $buttons[(string)$name] = $this->readButton((string)$name, $button);
        }

        uasort($buttons, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);
        return $buttons;
    }

    private function readButton(string $name, array $button): array
    {
        $options = [];
        foreach ((array)($button['options'] ?? []) as $index => $option) {
            if (is_array($option) && !empty($option['label'])) {
                $optionName = (string)($option['id_hard'] ?? $option['id'] ?? $name.'_'.$index);
                $options[$optionName] = $this->readButton($optionName, $option);
            }
        }

        $actions = [];
        $mageInit = $button['data_attribute']['mage-init'] ?? [];
        $adapterActions = array_merge(
            (array)($mageInit['buttonAdapter']['actions'] ?? []),
            (array)($mageInit['Magento_Ui/js/form/button-adapter']['actions'] ?? [])
        );
        foreach ($adapterActions as $action) {
            if (is_array($action) && ($action['actionName'] ?? '') !== '') {
                $params = array_values((array)($action['params'] ?? []));
                $actionName = (string)$action['actionName'];
                $actions[] = [
                    'action' => $actionName === 'saveFormHandler' ? 'save' : $actionName,
                    'redirect' => (bool)($params[0] ?? false),
                    'data' => is_array($params[1] ?? null) ? $params[1] : [],
                    'url' => is_string($params[0] ?? null) ? $params[0] : '',
                ];
            }
        }

        if (isset($mageInit['button']['event']) && $mageInit['button']['event'] === 'save') {
            $actions[] = ['action' => 'save', 'redirect' => true, 'data' => []];
        }

        if (isset($mageInit['button']['event']) && $mageInit['button']['event'] === 'saveAndContinueEdit') {
            $actions[] = ['action' => 'save', 'redirect' => false, 'data' => []];
        }

        return [
            'name' => $name,
            'label' => (string)$button['label'],
            'class' => (string)($button['class'] ?? ''),
            'sort_order' => (int)($button['sort_order'] ?? 0),
            'on_click' => (string)($button['on_click'] ?? ''),
            'url' => (string)($button['url'] ?? $button['data_attribute']['url'] ?? ''),
            'actions' => $actions,
            'options' => $options,
        ];
    }

    /**
     * Components declared in XML (like <dynamicRows> or <modal>) are prepared as generic containers, so their type
     * is detected from their configuration
     */
    private function getComponentType(UiComponentInterface $component, array $config): string
    {
        if (!empty($config['componentType'])) {
            return (string)$config['componentType'];
        }

        if (isset($config['recordTemplate'])) {
            return 'dynamicRows';
        }

        if (str_contains((string)($config['component'] ?? ''), 'modal-component')) {
            return 'modal';
        }

        return (string)$component->getComponentName();
    }

    /**
     * The submit URL is configured in the UI component XML, or added by the data provider (like product_form)
     */
    private function getSubmitUrl(array $dataProviderConfig, DataProviderInterface $dataProvider): string
    {
        $submitUrl = (string)($dataProviderConfig['submit_url'] ?? '');
        if ($submitUrl !== '') {
            return $submitUrl;
        }

        $data = $dataProvider->getData();
        return is_array($data) ? (string)($data['config']['submit_url'] ?? '') : '';
    }

    private function joinScope(string $scope, string $dataScope): string
    {
        if ($dataScope === '' || str_contains($dataScope, '${')) {
            return $scope;
        }

        if ($scope === '') {
            // Top-level scopes can include the root scope of the form provider (like data.product)
            return $dataScope === 'data' ? '' : (str_starts_with($dataScope, 'data.') ? substr($dataScope, 5) : $dataScope);
        }

        return $scope.'.'.$dataScope;
    }

    private function getPostName(string $path): string
    {
        $segments = explode('.', $path);
        $name = array_shift($segments);
        foreach ($segments as $segment) {
            $name .= '['.$segment.']';
        }

        return (string)$name;
    }
}
