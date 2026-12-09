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
    ) {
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
