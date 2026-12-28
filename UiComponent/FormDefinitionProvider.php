<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponentInterface;

/**
 * Loads a UI component form for the item of the current request, with its definition and data
 */
class FormDefinitionProvider
{
    /** @var UiComponentInterface[] */
    private array $forms = [];

    /** @var FormDefinition[] */
    private array $definitions = [];

    public function __construct(
        private readonly ListingLoader $componentLoader,
        private readonly FormDefinitionReader $formDefinitionReader,
        private readonly RequestInterface $request,
    ) {
    }

    public function get(string $namespace, string $routeBase = ''): FormDefinition
    {
        $key = $namespace.'|'.$routeBase;
        if (false === isset($this->definitions[$key])) {
            $this->definitions[$key] = $this->componentLoader->runInRoute(
                $routeBase,
                fn () => $this->formDefinitionReader->read($this->getForm($namespace, $routeBase))
            );
        }

        return $this->definitions[$key];
    }

    /**
     * @return array Values of the requested item by field code, or the default values for a new item
     */
    public function getValues(string $namespace, string|int|null $identifier, string $routeBase = ''): array
    {
        return $this->get($namespace, $routeBase)->extractValues(
            $this->getData($namespace, $identifier, $routeBase)
        );
    }

    /**
     * @return array<string, string> Data of the form data provider that is not handled by a field
     */
    public function getExtraData(string $namespace, string|int|null $identifier, string $routeBase = ''): array
    {
        return $this->get($namespace, $routeBase)->extractExtraData(
            $this->getData($namespace, $identifier, $routeBase)
        );
    }

    /**
     * The data of the form data provider for an item (or a new item)
     */
    public function getData(string $namespace, string|int|null $identifier, string $routeBase): array
    {
        $data = (array)$this->componentLoader->runInRoute(
            $routeBase,
            fn () => $this->formDefinitionReader->getAuthorizedDataProvider($this->getForm($namespace, $routeBase))
                ->getData()
        );

        if ($identifier !== null && $identifier !== '' && isset($data[$identifier]) && is_array($data[$identifier])) {
            return $data[$identifier];
        }

        if (isset($data['']) && is_array($data[''])) {
            return $data[''];
        }

        return [];
    }

    private function getForm(string $namespace, string $routeBase): UiComponentInterface
    {
        $key = $namespace.'|'.$routeBase;
        if (false === isset($this->forms[$key])) {
            $this->forms[$key] = $this->componentLoader->load($namespace, $this->request->getParams(), $routeBase);
        }

        return $this->forms[$key];
    }
}
