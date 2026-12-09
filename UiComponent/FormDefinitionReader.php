<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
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
     */
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly OptionsNormalizer $optionsNormalizer,
        private readonly AuthorizationInterface $authorization,
        private readonly array $fieldTypes = [
            'input' => 'input',
            'hidden' => 'input',
            'textarea' => 'textarea',
            'select' => 'select',
            'multiselect' => 'multiselect',
            'checkbox' => 'switch',
            'date' => 'date',
            'wysiwyg' => 'editor',
        ],
    ) {
    }

    public function read(UiComponentInterface $form): FormDefinition
    {
        $fieldsets = [];
        $fields = [];
        $this->walk($form, '', 'base', $fieldsets, $fields);

        $dataProvider = $form->getContext()->getDataProvider();
        $dataProviderConfig = (array)$dataProvider->getConfigData();

        return new FormDefinition(
            namespace: (string)$form->getName(),
            primaryFieldName: (string)$dataProvider->getPrimaryFieldName(),
            requestFieldName: (string)$dataProvider->getRequestFieldName(),
            submitUrl: (string)($dataProviderConfig['submit_url'] ?? ''),
            fieldsets: $fieldsets,
            fields: $fields,
            buttons: $this->readButtons($form),
            aclResource: (string)($dataProviderConfig['aclResource'] ?? ''),
        );
    }

    private function walk(
        UiComponentInterface $component,
        string $scope,
        string $fieldsetCode,
        array &$fieldsets,
        array &$fields
    ): void {
        foreach ($component->getChildComponents() as $child) {
            if ($child instanceof DataSource) {
                continue;
            }

            $config = (array)$child->getData('config');
            $childScope = $this->joinScope($scope, (string)($config['dataScope'] ?? ''));

            if ($child instanceof Fieldset) {
                $code = (string)$child->getName();
                $fieldsets[$code] = [
                    'code' => $code,
                    'label' => (string)($config['label'] ?? ''),
                    'sort_order' => (int)($config['sortOrder'] ?? count($fieldsets) * 10),
                    'visible' => !isset($config['visible']) || (bool)$config['visible'],
                    'collapsible' => !empty($config['collapsible']),
                    'opened' => empty($config['collapsible']) || !empty($config['opened']),
                ];
                $this->walk($child, $childScope, $code, $fieldsets, $fields);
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

            $this->walk($child, $childScope, $fieldsetCode, $fieldsets, $fields);
        }
    }

    private function readField(UiComponentInterface $field, string $path, string $fieldsetCode, int $index): array
    {
        $config = (array)$field->getData('config');
        $formElement = (string)($config['formElement'] ?? 'input');
        $validation = (array)($config['validation'] ?? []);
        $fieldType = $this->fieldTypes[$formElement] ?? self::FIELD_TYPE_UNSUPPORTED;

        $data = [
            'code' => str_replace('.', '__', $path),
            'name' => (string)$field->getName(),
            'path' => $path,
            'post_name' => $this->getPostName($path),
            'label' => (string)($config['label'] ?? ''),
            'form_element' => $formElement,
            'field_type' => $fieldType,
            'fieldset' => $fieldsetCode,
            'sort_order' => isset($config['sortOrder']) && is_numeric($config['sortOrder'])
                ? (int)$config['sortOrder'] : $index,
            'visible' => (!isset($config['visible']) || (bool)$config['visible']) && $formElement !== 'hidden',
            'disabled' => !empty($config['disabled']),
            'required' => !empty($validation['required-entry']),
            'notice' => (string)($config['notice'] ?? ''),
            'data_type' => (string)($config['dataType'] ?? ''),
            'supported' => $fieldType !== self::FIELD_TYPE_UNSUPPORTED,
        ];

        if (array_key_exists('default', $config)) {
            $data['default'] = $config['default'];
        }

        if (isset($config['valueMap']) && is_array($config['valueMap'])) {
            $data['value_map'] = [
                'true' => (string)($config['valueMap']['true'] ?? '1'),
                'false' => (string)($config['valueMap']['false'] ?? '0'),
            ];
        }

        if (in_array($formElement, ['select', 'multiselect'], true)) {
            $data['options'] = $this->optionsNormalizer->normalize($config['options'] ?? []);
            $data['empty_option'] = !empty($config['caption']) ? (string)$config['caption'] : '';
        }

        return $data;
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
        foreach ((array)($mageInit['buttonAdapter']['actions'] ?? []) as $action) {
            if (is_array($action) && ($action['actionName'] ?? '') !== '') {
                $params = array_values((array)($action['params'] ?? []));
                $actions[] = [
                    'action' => (string)$action['actionName'],
                    'redirect' => (bool)($params[0] ?? false),
                    'data' => is_array($params[1] ?? null) ? $params[1] : [],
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
            'url' => (string)($button['url'] ?? ''),
            'actions' => $actions,
            'options' => $options,
        ];
    }

    private function joinScope(string $scope, string $dataScope): string
    {
        if ($dataScope === '' || str_contains($dataScope, '${')) {
            return $scope;
        }

        return $scope === '' ? $dataScope : $scope.'.'.$dataScope;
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
