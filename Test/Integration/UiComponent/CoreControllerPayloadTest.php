<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Loki\AdminComponents\UiComponent\MuiParamsBuilder;
use Magento\Cms\Api\PageRepositoryInterface;
use Loki\AdminComponents\Test\Fixture\CmsPage as PageFixture;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Customer\Model\Customer;
use Magento\Framework\Filesystem;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Ui\Model\Export\ConvertToCsv;
use Magento\Ui\Model\Export\ConvertToXml;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Proves that the payloads that a Loki grid posts are accepted by the original core controllers of UI components
 *
 * @magentoAppArea adminhtml
 */
class CoreControllerPayloadTest extends AbstractBackendController
{
    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki mass one', 'active' => true], 'one')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki mass two', 'active' => true], 'two')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki mass three', 'active' => true], 'three')]
    public function testMassActionWithSelectedIdsIsAcceptedByTheCoreController(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $selectedIds = [(int)$fixtures->get('one')->getId(), (int)$fixtures->get('two')->getId()];

        $this->post('backend/cms/page/massDisable', $this->selectionFields('loki_mass_selected') + [
            'selected' => array_map('strval', $selectedIds),
        ]);

        $this->assertSame([false, false, true], $this->getActiveStates($fixtures));
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all one', 'active' => true], 'one')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all two', 'active' => true], 'two')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all three', 'active' => true], 'three')]
    public function testSelectAllWithExclusionsUsesTheFiltersOfTheLokiGrid(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();

        $state = $this->createState('loki_mass_all');
        $state->setFilter('title', 'Loki select-all', 'like');

        $this->post('backend/cms/page/massDisable', $this->selectionFields('loki_mass_all', $state) + [
            'excluded' => [(string)$fixtures->get('two')->getId()],
        ]);

        $this->assertSame([false, true, false], $this->getActiveStates($fixtures));
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all-none one', 'active' => true], 'one')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all-none two', 'active' => true], 'two')]
    #[DataFixture(PageFixture::class, ['title' => 'Loki select-all-none three', 'active' => true], 'three')]
    public function testSelectAllWithoutExclusionsSendsExcludedFalse(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();

        $state = $this->createState('loki_mass_none');
        $state->setSearch('');
        $state->setFilter('title', 'Loki select-all-none', 'like');

        $this->post('backend/cms/page/massDisable', $this->selectionFields('loki_mass_none', $state) + [
            'excluded' => 'false',
        ]);

        $this->assertSame([false, false, false], $this->getActiveStates($fixtures));
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki inline before', 'identifier' => 'loki-inline', 'active' => true], 'page')]
    public function testInlineEditPayloadIsAcceptedByTheCoreController(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $pageId = (string)$page->getId();

        $this->getRequest()->setParam('isAjax', 'true');
        $this->post('backend/cms/page/inlineEdit', [
            'isAjax' => 'true',
            'items' => [
                $pageId => [
                    'page_id' => $pageId,
                    'title' => 'Loki inline after',
                    'identifier' => 'loki-inline',
                    'page_layout' => '1column',
                    'is_active' => '1',
                ],
            ],
        ]);

        $result = Bootstrap::getObjectManager()->get(Json::class)->unserialize((string)$this->getResponse()->getBody());
        $this->assertFalse($result['error'], implode(', ', $result['messages'] ?? []));

        $savedPage = Bootstrap::getObjectManager()->create(PageRepositoryInterface::class)->getById($pageId);
        $this->assertSame('Loki inline after', $savedPage->getTitle());
    }

    #[DbIsolation(true)]
    #[DataFixture(CustomerFixture::class, ['email' => 'loki-export-alpha@example.com'], 'alpha')]
    #[DataFixture(CustomerFixture::class, ['email' => 'loki-export-beta@example.com'], 'beta')]
    public function testExportUsesTheFiltersOfTheLokiGrid(): void
    {
        $state = $this->createState('loki_export');
        $state->setFilter('email', 'loki-export-alpha', 'like');

        $body = $this->export(ConvertToCsv::class, 'getCsvFile', $this->selectionFields('loki_export', $state, 'customer_listing') + [
            'excluded' => 'false',
        ]);
        $this->assertStringContainsString('loki-export-alpha@example.com', $body);
        $this->assertStringNotContainsString('loki-export-beta@example.com', $body);
    }

    #[DbIsolation(true)]
    #[DataFixture(CustomerFixture::class, ['email' => 'loki-export-gamma@example.com'], 'gamma')]
    #[DataFixture(CustomerFixture::class, ['email' => 'loki-export-delta@example.com'], 'delta')]
    public function testExportOfSelectedIdsOnly(): void
    {
        $gamma = DataFixtureStorageManager::getStorage()->get('gamma');

        $body = $this->export(ConvertToXml::class, 'getXmlFile', $this->selectionFields('loki_export_selected', null, 'customer_listing') + [
            'selected' => [(string)$gamma->getId()],
        ]);
        $this->assertStringContainsString('loki-export-gamma@example.com', $body);
        $this->assertStringNotContainsString('loki-export-delta@example.com', $body);
    }

    /**
     * Runs the converter of the core controllers mui/export/gridToCsv and mui/export/gridToXml with the payload of
     * a Loki grid, and returns the exported file
     */
    private function export(string $converterClass, string $method, array $params): string
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $customerIds = [];
        foreach (['alpha', 'beta', 'gamma', 'delta'] as $name) {
            $customer = $fixtures->get($name);
            if ($customer !== null) {
                $customerIds[] = (int)$customer->getId();
            }
        }

        Bootstrap::getObjectManager()->get(IndexerRegistry::class)
            ->get(Customer::CUSTOMER_GRID_INDEXER_ID)
            ->reindexList($customerIds);

        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($params);
        $request->setParams($params);

        $file = Bootstrap::getObjectManager()->create($converterClass)->{$method}();
        $directory = Bootstrap::getObjectManager()->get(Filesystem::class)->getDirectoryWrite(DirectoryList::VAR_DIR);
        $content = $directory->readFile($file['value']);
        $directory->delete($file['value']);

        return $content;
    }

    private function post(string $uri, array $params): void
    {
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($params);
        $request->setParams($params);
        $this->dispatch($uri);
    }

    private function selectionFields(string $stateNamespace, ?State $state = null, string $namespace = 'cms_page_listing'): array
    {
        $om = Bootstrap::getObjectManager();
        $state ??= $this->createState($stateNamespace);
        $definition = $om->create(ListingDefinitionProvider::class)->get($namespace);
        $params = $om->create(MuiParamsBuilder::class)->buildSelectionParams($state, $definition);
        $params['namespace'] = $namespace;

        return $params;
    }

    private function createState(string $namespace): State
    {
        return Bootstrap::getObjectManager()->create(State::class, ['namespace' => $namespace]);
    }

    private function getActiveStates($fixtures): array
    {
        $repository = Bootstrap::getObjectManager()->create(PageRepositoryInterface::class);
        return array_map(
            fn (string $name) => (bool)$repository->getById($fixtures->get($name)->getId())->isActive(),
            ['one', 'two', 'three']
        );
    }
}
