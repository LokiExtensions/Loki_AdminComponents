<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

class ListingDefinitionProvider
{
    /** @var ListingDefinition[] */
    private array $definitions = [];

    public function __construct(
        private readonly ListingLoader $listingLoader,
        private readonly ListingDefinitionReader $listingDefinitionReader,
    ) {
    }

    public function get(string $namespace): ListingDefinition
    {
        if (false === isset($this->definitions[$namespace])) {
            $listing = $this->listingLoader->load($namespace);
            $this->definitions[$namespace] = $this->listingDefinitionReader->read($listing);
        }

        return $this->definitions[$namespace];
    }
}
