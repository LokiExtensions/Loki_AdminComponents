<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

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

            if ($this->selectsFirstOption($field, $value)) {
                $value = (string)$field['options'][0]['value'];
            }

            $values[$code] = $value;
        }

        return $values;
    }

    /**
     * Data of the form data provider that is not handled by a field (like parent_id of an address). The core form
     * posts all data of its provider, so this data is posted too.
     *
     * @return array<string, string>
     */
    public function extractExtraData(array $data): array
    {
        $fieldRoots = [];
        foreach ($this->fields as $field) {
            $fieldRoots[explode('.', (string)$field['path'])[0]] = true;
        }

        $extraData = [];
        foreach ($data as $key => $value) {
            if (isset($fieldRoots[(string)$key]) || false === is_scalar($value)) {
                continue;
            }

            $extraData[(string)$key] = (string)$value;
        }

        return $extraData;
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
