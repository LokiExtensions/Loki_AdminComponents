<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\Ui\Api\BookmarkManagementInterface;

/**
 * Proves that Loki grids and core UI grids share the same bookmarks (live state and saved views)
 *
 * @magentoAppArea adminhtml
 */
class BookmarkInteropTest extends AbstractBackendController
{
    private const NAMESPACE = 'cms_page_listing';

    #[DbIsolation(true)]
    public function testLiveStateSavedByTheCoreGridIsLoadedByLoki(): void
    {
        $this->saveViaMui([
            'current' => [
                'search' => ['value' => 'from core'],
                'paging' => ['pageSize' => 50, 'current' => 1],
                'columns' => ['title' => ['visible' => true, 'sorting' => 'desc']],
                'filters' => ['applied' => ['placeholder' => true, 'title' => 'abc']],
            ],
        ]);

        $state = $this->createState();
        $state->hydrateFromBookmark(['title' => 'like']);

        $this->assertSame('from core', $state->getSearch());
        $this->assertSame(50, $state->getLimit());
        $this->assertSame('title', $state->getSortBy());
        $this->assertSame('DESC', $state->getSortDirection());
        $this->assertSame('abc', $state->getFilterState('title')?->getValue());
    }

    #[DbIsolation(true)]
    public function testLiveStateSavedByLokiIsWhatTheCoreGridReads(): void
    {
        $state = $this->createState();
        $state->setSearch('from loki');
        $state->setLimit(30);
        $state->setFilter('title', 'xyz', 'like');
        $state->setSorting('page_id', 'ASC');

        $config = $this->getBookmarkConfig('current');

        $this->assertSame('from loki', $config['current']['search']['value']);
        $this->assertSame(30, $config['current']['paging']['pageSize']);
        $this->assertTrue($config['current']['filters']['applied']['placeholder']);
        $this->assertSame('xyz', $config['current']['filters']['applied']['title']);
        $this->assertSame('asc', $config['current']['columns']['page_id']['sorting']);
        $this->assertArrayNotHasKey('views', $config);
    }

    #[DbIsolation(true)]
    public function testViewsSavedByLokiCanBeActivatedByTheCoreGrid(): void
    {
        $state = $this->createState();
        $state->setSearch('my view search');

        $loader = Bootstrap::getObjectManager()->get(BookmarkLoader::class);
        $identifier = $loader->saveView(self::NAMESPACE, 'Loki view');

        $viewConfig = $this->getBookmarkConfig($identifier);
        $this->assertSame('Loki view', $viewConfig['views'][$identifier]['label']);
        $this->assertSame('my view search', $viewConfig['views'][$identifier]['data']['search']['value']);

        $state->setSearch('changed');
        $this->saveViaMui(['activeIndex' => $identifier]);

        $this->assertSame($identifier, $loader->getActiveViewIdentifier(self::NAMESPACE));
        $this->assertSame('my view search', $loader->getBookmarkData(self::NAMESPACE)['search']['value']);
    }

    #[DbIsolation(true)]
    public function testViewsSavedByTheCoreGridAreListedAndSwitchedByLoki(): void
    {
        $this->saveViaMui([
            'views' => [
                '_1700000000000' => [
                    'label' => 'Core view',
                    'index' => '_1700000000000',
                    'editable' => true,
                    'data' => ['search' => ['value' => 'core view search']],
                    'value' => 'Core view',
                ],
            ],
        ]);

        $loader = Bootstrap::getObjectManager()->get(BookmarkLoader::class);
        $views = $loader->getViews(self::NAMESPACE);
        $this->assertSame('Core view', $views['_1700000000000']['label']);

        $this->assertTrue($loader->switchView(self::NAMESPACE, 'default'));
        $this->assertTrue($loader->switchView(self::NAMESPACE, '_1700000000000'));
        $this->assertSame('core view search', $loader->getBookmarkData(self::NAMESPACE)['search']['value']);
        $this->assertTrue($loader->deleteView(self::NAMESPACE, '_1700000000000'));
        $this->assertArrayNotHasKey('_1700000000000', $loader->getViews(self::NAMESPACE));
    }

    private function saveViaMui(array $data): void
    {
        $json = Bootstrap::getObjectManager()->get(Json::class)->serialize($data);
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue(['namespace' => self::NAMESPACE, 'data' => $json]);
        $request->setParams(['namespace' => self::NAMESPACE, 'data' => $json]);
        $this->dispatch('backend/mui/bookmark/save');
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->resetRequest();
    }

    private function getBookmarkConfig(string $identifier): array
    {
        $bookmark = Bootstrap::getObjectManager()->get(BookmarkManagementInterface::class)
            ->getByIdentifierNamespace($identifier, self::NAMESPACE);
        $this->assertNotNull($bookmark, 'Bookmark "'.$identifier.'" does not exist');

        return $bookmark->getConfig();
    }

    private function createState(): State
    {
        $this->assertNotNull(Bootstrap::getObjectManager()->get(Session::class)->getUser());

        return Bootstrap::getObjectManager()->create(State::class, ['namespace' => self::NAMESPACE]);
    }
}
