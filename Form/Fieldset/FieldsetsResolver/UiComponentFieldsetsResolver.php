<?php declare(strict_types=1);

namespace Loki\AdminComponents\Form\Fieldset\FieldsetsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Form\Fieldset\Fieldset;
use Loki\AdminComponents\Form\Fieldset\FieldsetFactory;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\Components\Component\ComponentRepository;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;

/**
 * Adds the fieldsets and fields of a UI component form (like cms_page_form) to a Loki form
 */
class UiComponentFieldsetsResolver implements FieldsetsResolverInterface
{
    private const FIELD_KEYS = [
        'code', 'label', 'field_type', 'sort_order', 'visible', 'required', 'options', 'empty_option',
        'value_map', 'description', 'notice', 'form_element', 'post_name', 'supported', 'filter_by', 'custom_entry',
        'has_service', 'use_default', 'scope_label',
        'editor_config', 'disabled_by',
    ];

    public function __construct(
        private readonly FieldsetFactory $fieldsetFactory,
        private readonly FieldFactory $fieldFactory,
        private readonly LayoutInterface $layout,
    ) {
    }

    public function resolve(ComponentRepository $repository, array $fieldsets = []): array
    {
        if (false === $repository instanceof FormRepository) {
            return $fieldsets;
        }

        $providerHandler = $repository->getProviderHandler();
        if (false === $providerHandler instanceof UiFormHandler) {
            return $fieldsets;
        }

        $definition = $providerHandler->getDefinition($repository->getProvider());
        $uiFieldsets = $definition->getFieldsets();
        uasort($uiFieldsets, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        $fieldsetObjects = ['base' => $this->fieldsetFactory->create('base')];
        foreach ($uiFieldsets as $code => $uiFieldset) {
            if (false === $uiFieldset['visible']) {
                continue;
            }

            $fieldsetObjects[$code] = $this->fieldsetFactory->create(
                $code,
                $uiFieldset['label'],
                collapsible: $uiFieldset['collapsible'] && $uiFieldset['label'] !== '',
                opened: $uiFieldset['opened'],
            );
        }

        $uiFields = $definition->getFields();
        uasort($uiFields, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);
        foreach ($uiFields as $uiField) {
            $fieldData = array_intersect_key($uiField, array_flip(self::FIELD_KEYS));
            if (!empty($uiField['disabled'])) {
                $fieldData['field_attributes'] = ['disabled' => 'disabled'];
            }

            if (false === isset($fieldsetObjects[$uiField['fieldset']])) {
                $fieldData['visible'] = false;
            }

            $field = $this->fieldFactory->create($this->layout->createBlock(Template::class), $fieldData);
            $fieldset = $fieldsetObjects[$uiField['fieldset']] ?? $fieldsetObjects['base'];
            $fieldset->addField($field);
        }

        foreach ($fieldsetObjects as $code => $fieldset) {
            $fieldsets[$code] = $fieldset;
        }

        return $fieldsets;
    }
}
