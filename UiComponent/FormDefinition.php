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
    ) {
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

            $values[$code] = $value;
        }

        return $values;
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
