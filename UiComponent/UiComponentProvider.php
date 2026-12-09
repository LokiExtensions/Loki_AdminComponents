<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Grid provider that refers to a UI component listing (like cms_page_listing) by its namespace
 */
class UiComponentProvider
{
    public function __construct(
        private readonly string $namespace,
    ) {
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }
}
