<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Grid;

use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Component\Grid\GridContext;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Test\Integration\Stub\SensitiveArrayProvider;
use Loki\Components\Component\Component;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AppArea('adminhtml')]
class GridDataExposureTest extends TestCase
{
    private static int $blockCounter = 0;

    protected function tearDown(): void
    {
        $this->getObjectManager()->removeSharedInstance(ReadAuthorization::class);
    }

    public function testSensitiveColumnsAreNotExposed(): void
    {
        $this->allowRead();
        $viewModel = $this->getGridViewModel(['acl_resource' => 'Magento_Backend::admin']);

        $this->assertSame(['id', 'username'], $viewModel->getAvailableColumnCodes());
        $this->assertSame(['id', 'username'], $viewModel->getActiveColumns());
    }

    public function testHiddenColumnsArgumentHidesColumns(): void
    {
        $this->allowRead();
        $viewModel = $this->getGridViewModel([
            'acl_resource' => 'Magento_Backend::admin',
            'hidden_columns' => ['username'],
        ]);

        $this->assertSame(['id'], $viewModel->getAvailableColumnCodes());
    }

    public function testGridWithoutAclResourceReturnsNoItems(): void
    {
        $this->allowRead();
        $viewModel = $this->getGridViewModel();

        $this->assertSame([], $viewModel->getItems());
        $this->assertNull($viewModel->getCurrentItem(1));
    }

    public function testGridWithAclResourceReturnsItems(): void
    {
        $this->allowRead();
        $viewModel = $this->getGridViewModel(['acl_resource' => 'Magento_Backend::admin']);

        $this->assertCount(2, $viewModel->getItems());
        $this->assertSame('admin', $viewModel->getCurrentItem(1)?->getData('username'));
    }

    public function testStaticFiltersApplyToSingleItems(): void
    {
        $this->allowRead();
        $viewModel = $this->getGridViewModel([
            'acl_resource' => 'Magento_Backend::admin',
            'static_filters' => [['field' => 'username', 'value' => 'admin', 'condition_type' => 'equals']],
        ]);

        $this->assertCount(1, $viewModel->getItems());
        $this->assertSame('admin', $viewModel->getCurrentItem(1)?->getData('username'));
        $this->assertNull($viewModel->getCurrentItem(2));
    }

    private function allowRead(): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        $this->getObjectManager()->addSharedInstance(
            new ReadAuthorization($authorization, $this->createStub(LoggerInterface::class)),
            ReadAuthorization::class
        );
    }

    private function getGridViewModel(array $blockData = []): GridViewModel
    {
        $objectManager = $this->getObjectManager();
        $blockName = 'loki_admin_components_test_grid_'.(++self::$blockCounter);

        $block = $objectManager->get(LayoutInterface::class)->createBlock(Template::class, $blockName);
        $block->addData([
            'namespace' => $blockName,
            'provider' => new SensitiveArrayProvider(),
            ...$blockData,
        ]);

        $component = $objectManager->create(Component::class, [
            'name' => $blockName,
            'viewModelClass' => GridViewModel::class,
            'repositoryClass' => GridRepository::class,
            'context' => $objectManager->create(GridContext::class),
        ]);

        /** @var GridViewModel $viewModel */
        $viewModel = $component->getViewModel();

        return $viewModel;
    }

    private function getObjectManager(): ObjectManager
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager;
    }
}
