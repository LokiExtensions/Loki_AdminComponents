<?php declare(strict_types=1);

namespace Loki\AdminComponents\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Lists the scopes (all store views and every store view) that the current admin page can be opened in
 */
class StoreSwitcher implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $urlBuilder,
        private readonly RequestInterface $request,
    ) {
    }

    /**
     * @return array<int, array{type: string, label: string, url: string, selected: bool}>
     */
    public function getOptions(): array
    {
        if ($this->storeManager->isSingleStoreMode()) {
            return [];
        }

        $options = [];
        $storeIds = [];
        foreach ($this->storeManager->getWebsites() as $website) {
            $options[] = $this->createOption('website', (string)$website->getName());
            foreach ($website->getGroups() as $group) {
                $options[] = $this->createOption('group', (string)$group->getName());
                foreach ($group->getStores() as $store) {
                    $storeIds[] = (int)$store->getId();
                    $options[] = $this->createOption('store', (string)$store->getName(), (int)$store->getId());
                }
            }
        }

        $currentStoreId = (int)$this->request->getParam('store', 0);
        $currentStoreId = in_array($currentStoreId, $storeIds, true) ? $currentStoreId : 0;
        array_unshift($options, $this->createOption('all', (string)__('All Store Views'), 0));

        foreach ($options as $index => $option) {
            $options[$index]['selected'] = $option['url'] !== '' && $option['store_id'] === $currentStoreId;
            unset($options[$index]['store_id']);
        }

        return $options;
    }

    private function createOption(string $type, string $label, ?int $storeId = null): array
    {
        return [
            'type' => $type,
            'label' => $label,
            'url' => $storeId === null ? '' : $this->urlBuilder->getUrl('*/*/*', ['_current' => true, 'store' => $storeId]),
            'store_id' => $storeId,
            'selected' => false,
        ];
    }
}
