<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use IntlDateFormatter;

/**
 * Everything that a Loki form needs to know about a UI component form (like cms_page_form)
 */
class FormDefinition
{
    /**
     * @param array<string, array{code: string, label: string, sort_order: int, visible: bool, collapsible: bool, opened: bool}> $fieldsets
     * @param array<string, array> $fields Field data (code, path, post_name, label, field_type, ...) by field code
     * @param array<string, array> $buttons Buttons (label, class, sort_order, on_click, actions, options) by name
     */
    public function __construct(
        private readonly string $namespace,
        private readonly string $primaryFieldName,
        private readonly string $requestFieldName,
        private readonly string $submitUrl,
        private readonly array $fieldsets = [],
        private readonly array $fields = [],
        private readonly array $buttons = [],
        private readonly string $aclResource = '',
        private readonly bool $ajaxSave = false,
        private readonly string $deleteConfirmationMessage = '',
    ) {
    }

    public function getDeleteConfirmationMessage(): string
    {
        return $this->deleteConfirmationMessage;
    }

    /**
     * Whether the core form saves via AJAX (the submit URL returns JSON with "error" and "messages")
     */
    public function isAjaxSave(): bool
    {
        return $this->ajaxSave;
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }

    public function getPrimaryFieldName(): string
    {
        return $this->primaryFieldName;
    }

    public function getRequestFieldName(): string
    {
        return $this->requestFieldName;
    }

    public function getSubmitUrl(): string
    {
        return $this->submitUrl;
    }

    public function getFieldsets(): array
    {
        return $this->fieldsets;
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    public function getButtons(): array
    {
        return $this->buttons;
    }

    public function getAclResource(): string
    {
        return $this->aclResource;
    }

    /**
     * A copy of this definition without the given fieldsets (including their child fieldsets) and fields. Their
     * data is still posted, because it becomes extra data.
     *
     * @param string[] $fieldsetCodes
     * @param string[] $fieldCodes
     */
    public function without(array $fieldsetCodes, array $fieldCodes = []): self
    {
        if (empty($fieldsetCodes) && empty($fieldCodes)) {
            return $this;
        }

        $fieldsets = $this->fieldsets;
        do {
            $count = count($fieldsets);
            foreach ($fieldsets as $code => $fieldset) {
                $parent = (string)($fieldset['parent'] ?? '');
                if (in_array((string)$code, $fieldsetCodes, true) || ($parent !== '' && in_array($parent, $fieldsetCodes, true))) {
                    $fieldsetCodes[] = (string)$code;
                    unset($fieldsets[$code]);
                }
            }
        } while ($count !== count($fieldsets));

        $fields = array_filter(
            $this->fields,
            fn (array $field, string $code) => !in_array($code, $fieldCodes, true)
                && !in_array((string)$field['fieldset'], $fieldsetCodes, true),
            ARRAY_FILTER_USE_BOTH
        );

        return new self(
            $this->namespace,
            $this->primaryFieldName,
            $this->requestFieldName,
            $this->submitUrl,
            $fieldsets,
            $fields,
            $this->buttons,
            $this->aclResource,
            $this->ajaxSave,
            $this->deleteConfirmationMessage,
        );
    }

    /**
     * @return array<string, string> Names for "use_default[name]" by field code, for fields with a default value
     * of a parent scope (like a store view value that falls back to the default value)
     */
    public function getUseDefaultNames(): array
    {
        $names = [];
        foreach ($this->fields as $code => $field) {
            if (!empty($field['has_service']) && (string)($field['use_default_name'] ?? '') !== '') {
                $names[(string)$code] = (string)$field['use_default_name'];
            }
        }

        return $names;
    }

    /**
     * @return array<string, bool> Whether the field uses the default value of the parent scope, by field code
     */
    public function getUseDefaultStates(): array
    {
        $states = [];
        foreach (array_keys($this->getUseDefaultNames()) as $code) {
            $states[$code] = !empty($this->fields[$code]['use_default']);
        }

        return $states;
    }

    /**
     * @return array<string, string> Post names (like "customer[firstname]") by field code
     */
    public function getPostNames(): array
    {
        return array_map(fn (array $field) => (string)$field['post_name'], $this->fields);
    }

    /**
     * Turns the nested data of the form data provider into values by field code
     */
    public function extractValues(array $data): array
    {
        $values = [];
        foreach ($this->fields as $code => $field) {
            $value = $this->getByPath($data, (string)$field['path']);
            if ($value === null && array_key_exists('default', $field)) {
                $value = $field['default'];
            }

            if (($field['form_element'] ?? '') === 'multiselect') {
                $value = $this->toList($value);
            }

            if (isset($field['date_format']) && is_string($value)) {
                $value = $this->toIsoDate($value, (string)$field['date_format']);
            }

            if ($this->selectsFirstOption($field, $value)) {
                $value = (string)$field['options'][0]['value'];
            }

            $values[$code] = $value;
        }

        return $values;
    }

    /**
     * Data of the form data provider that is not handled by a field (like parent_id of an address or the categories
     * of a product). The core form posts all data of its provider, so this data is posted too.
     */
    public function extractExtraData(array $data): array
    {
        foreach ($this->fields as $field) {
            $data = $this->unsetByPath($data, explode('.', (string)$field['path']));
        }

        return $data;
    }

    /**
     * A core select without caption selects its first option when there is no value
     */
    private function selectsFirstOption(array $field, mixed $value): bool
    {
        return ($field['form_element'] ?? '') === 'select'
            && ($value === null || $value === '')
            && (string)($field['empty_option'] ?? '') === ''
            && isset($field['options'][0]['value']);
    }

    private function toIsoDate(string $value, string $format): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $matches) === 1) {
            return $matches[0];
        }

        $formatter = new IntlDateFormatter('en_US', IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $format);
        $formatter->setLenient(false);
        $timestamp = $value === '' ? false : $formatter->parse($value);

        return $timestamp === false ? $value : gmdate('Y-m-d', (int)$timestamp);
    }

    private function toList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return array_values(array_map(fn ($item) => is_scalar($item) ? (string)$item : $item, $value));
        }

        return array_map('strval', explode(',', (string)$value));
    }

    private function unsetByPath(array $data, array $segments): array
    {
        $segment = (string)array_shift($segments);
        if (false === array_key_exists($segment, $data)) {
            return $data;
        }

        if (empty($segments)) {
            unset($data[$segment]);
            return $data;
        }

        if (is_array($data[$segment])) {
            $data[$segment] = $this->unsetByPath($data[$segment], $segments);
        }

        return $data;
    }

    private function getByPath(array $data, string $path): mixed
    {
        foreach (explode('.', $path) as $segment) {
            if (false === is_array($data) || false === array_key_exists($segment, $data)) {
                return null;
            }

            $data = $data[$segment];
        }

        return $data;
    }
}
