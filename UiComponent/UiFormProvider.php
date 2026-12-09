<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Form provider that refers to a UI component form (like cms_page_form) by its namespace
 */
class UiFormProvider
{
    public function __construct(
        private readonly string $namespace,
        private readonly string $routeBase = '',
        private readonly array $excludedFieldsets = [],
        private readonly array $excludedFields = [],
    ) {
    }

    /**
     * @return string[] Codes of fieldsets that are not shown (like fieldsets with unsupported components)
     */
    public function getExcludedFieldsets(): array
    {
        return array_values(array_map('strval', $this->excludedFieldsets));
    }

    /**
     * @return string[] Codes of fields that are not shown, while their values are still posted
     */
    public function getExcludedFields(): array
    {
        return array_values(array_map('strval', $this->excludedFields));
    }

    /**
     * Route and controller of the core admin page of this UI component (like "cms/page")
     */
    public function getRouteBase(): string
    {
        return $this->routeBase;
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }
}
