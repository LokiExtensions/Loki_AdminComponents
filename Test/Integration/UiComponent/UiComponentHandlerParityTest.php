<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Loki\AdminComponents\Test\Fixture\CmsPage as PageFixture;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Compares the items of a Loki grid on top of a UI component with the JSON response of mui/index/render
 *
 * @magentoAppArea adminhtml
 */
class UiComponentHandlerParityTest extends AbstractBackendController
{
    public static function getScenarios(): array
    {
        return [
            'search' => ['Loki parity', []],
            'text filter' => ['', ['title' => ['like', 'parity b']]],
            'select filter' => ['Loki parity', ['is_active' => ['eq', '1']]],
            'range filter' => ['Loki parity', ['page_id' => ['from_to', ['from' => '1']]]],
        ];
    }

    /**
     * @param array<string, array{0: string, 1: string|array}> $filters
     */
    #[DataProvider('getScenarios')]
    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki parity alpha', 'identifier' => 'loki-parity-alpha', 'active' => true], 'alpha')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki parity beta', 'identifier' => 'loki-parity-beta', 'active' => false], 'beta')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki parity gamma', 'identifier' => 'loki-parity-gamma', 'active' => true], 'gamma')]
    public function testLokiItemsMatchMuiIndexRender(string $search, array $filters): void
    {
        $muiFilters = ['placeholder' => 'true'];
        foreach ($filters as $field => [, $value]) {
            $muiFilters[$field] = $value;
        }

        $this->getRequest()->setParams([
            'namespace' => 'cms_page_listing',
            'search' => $search,
            'filters' => $muiFilters,
            'sorting' => ['field' => 'title', 'direction' => 'desc'],
            'paging' => ['pageSize' => 20, 'current' => 1],
            'isAjax' => 'true',
        ]);
        $this->getRequest()->getHeaders()->addHeaderLine('Accept', 'application/json');
        $this->dispatch('backend/mui/index/render');
        $muiData = Bootstrap::getObjectManager()->get(Json::class)->unserialize(
            (string)$this->getResponse()->getBody()
        );

        $state = $this->createState('loki_parity_'.md5($search.json_encode($filters)));
        $state->setSearch($search);
        foreach ($filters as $field => [$conditionType, $value]) {
            $state->setFilter($field, $value, $conditionType);
        }
        $state->setSortBy('title');
        $state->setSortDirection('DESC');

        $handler = Bootstrap::getObjectManager()->create(UiComponentHandler::class);
        $items = $handler->getItems(new UiComponentProvider('cms_page_listing'), $state);

        $this->assertNotEmpty($muiData['items']);
        $this->assertSame(
            array_column($muiData['items'], 'page_id'),
            array_map(fn ($item) => $item->getData('page_id'), $items)
        );
        $this->assertSame((int)$muiData['totalRecords'], $state->getTotalItems());
        $this->assertSame(
            array_column($muiData['items'], 'actions'),
            array_map(fn ($item) => $item->getData('actions'), $items)
        );
        $this->assertSame(
            array_column($muiData['items'], 'store_id'),
            array_map(fn ($item) => $item->getData('store_id'), $items)
        );
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki single item'], 'page')]
    public function testGetItemLoadsOneRowThroughTheDataProvider(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $handler = Bootstrap::getObjectManager()->create(UiComponentHandler::class);

        $item = $handler->getItem(new UiComponentProvider('cms_page_listing'), (int)$page->getId());

        $this->assertSame('Loki single item', $item->getData('title'));
        $this->assertSame((string)$page->getId(), (string)$item->getId());
    }

    private function createState(string $namespace): State
    {
        return Bootstrap::getObjectManager()->create(State::class, ['namespace' => $namespace]);
    }
}
