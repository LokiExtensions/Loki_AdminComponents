<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Magento\Cms\Api\PageRepositoryInterface;
use Loki\AdminComponents\Test\Fixture\CmsPage as PageFixture;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Proves that the core form controllers accept the post of a Loki form, and that their redirects lead back to the
 * Loki pages when the post carries the "loki_ui" marker
 *
 * @magentoAppArea adminhtml
 */
class CoreFormRedirectTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $om = Bootstrap::getObjectManager();
        $om->addSharedInstance($om->create(UiUrlRewriter::class, ['rewrites' => [
            'cms/page/index' => 'loki_test/page/index',
            'cms/page/edit' => 'loki_test/page/form',
        ]]), UiUrlRewriter::class);
    }

    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->removeSharedInstance(UiUrlRewriter::class);
        parent::tearDown();
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki before', 'identifier' => 'loki-redirect'], 'page')]
    public function testSaveAndContinueRedirectsToTheLokiForm(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $this->post('backend/cms/page/save/back/edit', $this->getPostData((int)$page->getId(), 'Loki after') + ['loki_ui' => '1']);

        $this->assertRedirect($this->stringContains('/loki_test/page/form/page_id/'.$page->getId().'/'));
        $savedPage = Bootstrap::getObjectManager()->create(PageRepositoryInterface::class)->getById($page->getId());
        $this->assertSame('Loki after', $savedPage->getTitle());
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki close', 'identifier' => 'loki-close'], 'page')]
    public function testSaveAndCloseRedirectsToTheLokiGrid(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $this->post('backend/cms/page/save', $this->getPostData((int)$page->getId(), 'Loki closed') + ['loki_ui' => '1']);

        $this->assertRedirect($this->stringContains('/loki_test/page/index/'));
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki core', 'identifier' => 'loki-core'], 'page')]
    public function testCorePostsWithoutTheMarkerAreNotRewritten(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $this->post('backend/cms/page/save/back/edit', $this->getPostData((int)$page->getId(), 'Loki core 2'));

        $this->assertRedirect($this->stringContains('/cms/page/edit/page_id/'.$page->getId().'/'));
    }

    private function getPostData(int $pageId, string $title): array
    {
        return [
            'page_id' => (string)$pageId,
            'title' => $title,
            'identifier' => 'loki-page-'.$pageId,
            'is_active' => '1',
            'page_layout' => '1column',
            'store_id' => ['0'],
            'content' => '',
        ];
    }

    private function post(string $uri, array $params): void
    {
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($params);
        $this->dispatch($uri);
    }
}
