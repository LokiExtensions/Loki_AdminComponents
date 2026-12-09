<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\App\Request\HttpFactory as HttpRequestFactory;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;

/**
 * Creates and prepares a UI component listing exactly like the controller mui/index/render does, but with its own
 * request parameters (namespace, search, filters, sorting, paging)
 */
class ListingLoader
{
    /** @var UiComponentInterface[] */
    private array $components = [];

    public function __construct(
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly ContextFactory $contextFactory,
        private readonly HttpRequestFactory $requestFactory,
    ) {
    }

    public function load(string $namespace, array $params = []): UiComponentInterface
    {
        $params['namespace'] = $namespace;
        $cacheKey = $namespace.'|'.json_encode($params);
        if (isset($this->components[$cacheKey])) {
            return $this->components[$cacheKey];
        }

        $request = $this->requestFactory->create();
        $request->setParams($params);
        $context = $this->contextFactory->create([
            'namespace' => $namespace,
            'request' => $request,
        ]);

        $component = $this->uiComponentFactory->create($namespace, null, ['context' => $context]);
        $this->prepareComponent($component);

        $this->components[$cacheKey] = $component;
        return $component;
    }

    public function getDataSourceData(UiComponentInterface $component): array
    {
        $dataSourceData = $component->getContext()->getDataSourceData($component);
        $dataSource = (array)reset($dataSourceData);

        return (array)($dataSource['config']['data'] ?? []);
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }

        $component->prepare();
    }
}
