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

    public function get(string $namespace, string $routeBase = ''): ListingDefinition
    {
        $key = $namespace.'|'.$routeBase;
        if (false === isset($this->definitions[$key])) {
            $this->definitions[$key] = $this->listingLoader->runInRoute(
                $routeBase,
                fn () => $this->listingDefinitionReader->read($this->listingLoader->load($namespace, [], $routeBase))
            );
        }

        return $this->definitions[$key];
    }
}
