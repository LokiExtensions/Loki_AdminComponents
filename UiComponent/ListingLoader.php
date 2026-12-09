<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\HttpFactory as HttpRequestFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\LayoutFactory;

/**
 * Creates and prepares a UI component listing exactly like the controller mui/index/render does, but with its own
 * request parameters (namespace, search, filters, sorting, paging) and its own layout, so that the listing can be
 * loaded more than once per request
 */
class ListingLoader
{
    /** @var UiComponentInterface[] */
    private array $components = [];

    public function __construct(
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly ContextFactory $contextFactory,
        private readonly HttpRequestFactory $requestFactory,
        private readonly LayoutFactory $layoutFactory,
        private readonly RequestInterface $request,
        private readonly UrlInterface $urlBuilder,
    ) {
    }

    /**
     * @param string $routeBase Route and controller (like "cms/page") to resolve "*" in URLs of the component with
     */
    /**
     * @param array<string, string> $requestParams Parameters that are also set on the current request while loading,
     * because some core data providers read them from there (like parent_id of customer_address_listing)
     */
    public function load(
        string $namespace,
        array $params = [],
        string $routeBase = '',
        array $requestParams = []
    ): UiComponentInterface {
        $params = array_merge($params, $requestParams);
        $params['namespace'] = $namespace;
        $cacheKey = $namespace.'|'.$routeBase.'|'.json_encode($params);
        if (isset($this->components[$cacheKey])) {
            return $this->components[$cacheKey];
        }

        $this->components[$cacheKey] = $this->runInRoute(
            $routeBase,
            fn () => $this->createComponent($namespace, $params),
            $requestParams
        );

        return $this->components[$cacheKey];
    }

    public function getDataSourceData(
        UiComponentInterface $component,
        string $routeBase = '',
        array $requestParams = []
    ): array {
        return $this->runInRoute($routeBase, function () use ($component) {
            $dataSourceData = $component->getContext()->getDataSourceData($component);
            $dataSource = (array)reset($dataSourceData);

            return (array)($dataSource['config']['data'] ?? []);
        }, $requestParams);
    }

    /**
     * Runs a callback as if the current request is handled by a core controller (like cms/page/index), so that URLs
     * like "*\/*\/delete" in buttons and actions of a UI component point to the core routes
     */
    public function runInRoute(string $routeBase, callable $callback, array $requestParams = []): mixed
    {
        $segments = array_values(array_filter(explode('/', trim($routeBase, '/'))));
        if (false === $this->request instanceof HttpRequest) {
            return $callback();
        }

        if (!empty($requestParams)) {
            $originalParams = $this->request->getParams();
            $this->request->setParams($requestParams);
            try {
                return $this->runInRoute($routeBase, $callback);
            } finally {
                $this->request->clearParams();
                $this->request->setParams($originalParams);
            }
        }

        if (count($segments) < 2) {
            return $callback();
        }

        $routeName = $this->request->getRouteName();
        $controllerName = $this->request->getControllerName();
        $actionName = $this->request->getActionName();
        $this->request->setRouteName($segments[0]);
        $this->request->setControllerName($segments[1]);
        $this->request->setActionName($segments[2] ?? 'index');
        $this->resetUrlBuilder();

        try {
            return $callback();
        } finally {
            $this->request->setRouteName((string)$routeName);
            $this->request->setControllerName((string)$controllerName);
            $this->request->setActionName((string)$actionName);
            $this->resetUrlBuilder();
        }
    }

    private function resetUrlBuilder(): void
    {
        if ($this->urlBuilder instanceof DataObject) {
            $this->urlBuilder->unsetData('route_path');
        }
    }

    private function createComponent(string $namespace, array $params): UiComponentInterface
    {
        $request = $this->requestFactory->create();
        $request->setParams($params);
        $context = $this->contextFactory->create([
            'namespace' => $namespace,
            'request' => $request,
            'pageLayout' => $this->layoutFactory->create(),
        ]);

        $component = $this->uiComponentFactory->create($namespace, null, ['context' => $context]);
        $this->prepareComponent($component);

        return $component;
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }

        $component->prepare();
    }
}
