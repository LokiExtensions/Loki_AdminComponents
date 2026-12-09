<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Everything that a Loki grid needs to know about a UI component listing (like cms_page_listing)
 */
class ListingDefinition
{
    /**
     * @param array<string, array> $columns Column data (code, label, visible, position, sortable, ...) by column name
     * @param array<string, array> $filters Filter data (code, label, condition_type, field_type, options) by name
     * @param array<int, array> $massActions Mass actions (type, label, url, confirm, actions)
     * @param array<string, array> $buttons Toolbar buttons (label, url, class) by name
     * @param array<int, array> $exportOptions Export options (value, label, url)
     * @param array $editorConfig Inline editor configuration of the columns component (saveUrl, indexField, enabled)
     * @param array{field: string, direction: string}|null $defaultSorting
     */
    public function __construct(
        private readonly string $namespace,
        private readonly string $primaryFieldName,
        private readonly string $aclResource = '',
        private readonly array $columns = [],
        private readonly array $filters = [],
        private readonly array $massActions = [],
        private readonly array $buttons = [],
        private readonly array $exportOptions = [],
        private readonly array $editorConfig = [],
        private readonly bool $searchable = false,
        private readonly ?array $defaultSorting = null,
        private readonly bool $selectable = true,
    ) {
    }

    /**
     * Whether the listing has a selections column (row checkboxes)
     */
    public function isSelectable(): bool
    {
        return $this->selectable;
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }

    public function getPrimaryFieldName(): string
    {
        return $this->primaryFieldName;
    }

    /**
     * The primary field without table alias (main_table.entity_id becomes entity_id), as used in the rows
     */
    public function getIndexField(): string
    {
        $parts = explode('.', $this->primaryFieldName);
        return (string)end($parts);
    }

    public function getAclResource(): string
    {
        return $this->aclResource;
    }

    public function getColumns(): array
    {
        return $this->columns;
    }

    public function getColumn(string $name): ?array
    {
        return $this->columns[$name] ?? null;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function getMassActions(): array
    {
        return $this->massActions;
    }

    public function getButtons(): array
    {
        return $this->buttons;
    }

    public function getExportOptions(): array
    {
        return $this->exportOptions;
    }

    public function getEditorConfig(): array
    {
        return $this->editorConfig;
    }

    public function isInlineEditEnabled(): bool
    {
        return !empty($this->editorConfig['enabled']) && $this->getInlineEditSaveUrl() !== '';
    }

    public function getInlineEditSaveUrl(): string
    {
        return (string)($this->editorConfig['clientConfig']['saveUrl'] ?? '');
    }

    /**
     * @return string[]
     */
    public function getEditableColumnNames(): array
    {
        return array_keys(array_filter($this->columns, fn (array $column) => !empty($column['editor'])));
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function getDefaultSorting(): ?array
    {
        return $this->defaultSorting;
    }
}
