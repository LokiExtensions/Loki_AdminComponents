<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Grid provider that refers to a UI component listing (like cms_page_listing) by its namespace
 */
class UiComponentProvider
{
    public function __construct(
        private readonly string $namespace,
        private readonly string $routeBase = '',
        private readonly array $params = [],
    ) {
    }

    /**
     * @return array<string, string> Request parameters for the listing (like parent_id of an embedded listing)
     */
    public function getParams(): array
    {
        return $this->params;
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
