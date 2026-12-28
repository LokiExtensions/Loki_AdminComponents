<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Component\Grid;

use Loki\AdminComponents\Acl\ActionAuthorization;
use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\Action\ActionInterface;
use Loki\AdminComponents\Grid\Action\ActionListing;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Filter\StaticFilterMatcher;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\State\FilterStateFactory;
use Loki\AdminComponents\Grid\StateManager;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerInterface;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerListing;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Component\ComponentViewModelInterface;
use Magento\Backend\Model\Session;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class GridRepositoryAclTest extends TestCase
{
    public function testItemsAreNotLoadedWithoutReadPermission(): void
    {
        $providerHandlerListing = $this->createMock(ProviderHandlerListing::class);
        $providerHandlerListing->expects($this->never())->method('getByName');
        $providerHandlerListing->expects($this->never())->method('getByProvider');

        $repository = $this->getRepository([], true, null, $providerHandlerListing);

        $this->assertSame([], $repository->getItems());
        $this->assertNull($repository->getItem(1));
    }

    public function testItemOutsideStaticFiltersIsNotLoaded(): void
    {
        $providerHandler = $this->createStub(ProviderHandlerInterface::class);
        $providerHandler->method('getItem')->willReturnCallback(
            fn ($provider, $identifier) => new DataObject(['id' => $identifier, 'store_id' => $identifier])
        );

        $providerHandlerListing = $this->createStub(ProviderHandlerListing::class);
        $providerHandlerListing->method('getByName')->willReturn($providerHandler);

        $readAuthorization = $this->createStub(ReadAuthorization::class);
        $readAuthorization->method('isAllowed')->willReturn(true);

        $repository = $this->getRepository([], true, null, $providerHandlerListing, $readAuthorization);
        $repository->getViewModel()->getBlock()->addData([
            'provider' => new \stdClass(),
            'provider_handler' => 'test',
            'static_filters' => [['field' => 'store_id', 'value' => '1', 'condition_type' => 'eq']],
        ]);

        $this->assertSame(1, $repository->getItem(1)?->getData('id'));
        $this->assertNull($repository->getItem(2));
    }

    public function testEachItemIsLoadedFromAFreshProviderWhenProviderIsAClassName(): void
    {
        $providers = [new \stdClass(), new \stdClass()];
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->exactly(2))
            ->method('create')
            ->with('Vendor\\Module\\Collection')
            ->willReturnOnConsecutiveCalls(...$providers);

        $loadedFrom = [];
        $providerHandler = $this->createStub(ProviderHandlerInterface::class);
        $providerHandler->method('getItem')->willReturnCallback(
            function ($provider, $identifier) use (&$loadedFrom) {
                $loadedFrom[] = $provider;
                return new DataObject(['id' => $identifier]);
            }
        );

        $providerHandlerListing = $this->createStub(ProviderHandlerListing::class);
        $providerHandlerListing->method('getByName')->willReturn($providerHandler);

        $readAuthorization = $this->createStub(ReadAuthorization::class);
        $readAuthorization->method('isAllowed')->willReturn(true);

        $repository = $this->getRepository([], true, null, $providerHandlerListing, $readAuthorization, $objectManager);
        $repository->getViewModel()->getBlock()->addData([
            'provider' => 'Vendor\\Module\\Collection',
            'provider_handler' => 'test',
        ]);

        $this->assertSame(1, $repository->getItem(1)?->getData('id'));
        $this->assertSame(2, $repository->getItem(2)?->getData('id'));
        $this->assertSame($providers, $loadedFrom);
    }

    public function testInlineEditIsSkippedWithoutSavePermission(): void
    {
        $inlineEdit = $this->createMock(ActionInterface::class);
        $inlineEdit->expects($this->never())->method('execute');
        $search = $this->createMock(ActionInterface::class);
        $search->expects($this->once())->method('execute');

        $messageManager = $this->createMock(MessageManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage')
            ->with($this->callback(fn ($message) => (string)$message === 'You are not allowed to perform the action "inline_edit".'));

        $this->getRepository(['inline_edit' => $inlineEdit, 'search' => $search], false, $messageManager)
            ->saveValue(['inline_edit' => ['identifier' => 1, 'property' => 'name', 'value' => 'x']]);
    }

    public function testNoErrorWithoutSavePermissionWhenInlineEditIsNotRequested(): void
    {
        $inlineEdit = $this->createMock(ActionInterface::class);
        $inlineEdit->expects($this->never())->method('execute');
        $messageManager = $this->createMock(MessageManagerInterface::class);
        $messageManager->expects($this->never())->method('addErrorMessage');

        $this->getRepository(['inline_edit' => $inlineEdit], false, $messageManager)
            ->saveValue(['search' => 'foo']);
    }

    public function testInlineEditIsExecutedWithSavePermission(): void
    {
        $inlineEdit = $this->createMock(ActionInterface::class);
        $inlineEdit->expects($this->once())->method('execute');

        $this->getRepository(['inline_edit' => $inlineEdit], true)
            ->saveValue(['inline_edit' => ['identifier' => 1, 'property' => 'name', 'value' => 'x']]);
    }

    public function testFirstExportPersistsServerCalculatedDefaults(): void
    {
        $readAuthorization = $this->createStub(ReadAuthorization::class);
        $readAuthorization->method('isAllowed')->willReturn(true);
        $block = $this->createStub(Template::class);
        $repository = $this->getRepository([], true, readAuthorization: $readAuthorization, block: $block);
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([]);
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')->with('example', [
            'columns' => ['name' => ['visible' => true, 'sorting' => false]],
            'positions' => ['name' => 0],
        ]);
        $state = new State(
            $this->createStub(Session::class),
            $this->createStub(FilterStateFactory::class),
            $bookmarkLoader,
            'example'
        );
        $viewModel = $this->createPartialMock(GridViewModel::class, ['getBlock', 'getColumns', 'getState', 'getUiDefinition']);
        $viewModel->method('getBlock')->willReturn($block);
        $viewModel->expects($this->once())->method('getColumns')
            ->willReturn([new Column(['code' => 'name', 'visible' => true])]);
        $viewModel->method('getState')->willReturn($state);
        $component = $this->createStub(ComponentInterface::class);
        $component->method('getViewModel')->willReturn($viewModel);
        $repository->setComponent($component);

        $repository->saveValue(['prepareExport' => true]);
    }

    private function getRepository(
        array $actions,
        bool $isAllowed,
        ?MessageManagerInterface $messageManager = null,
        ?ProviderHandlerListing $providerHandlerListing = null,
        ?ReadAuthorization $readAuthorization = null,
        ?ObjectManagerInterface $objectManager = null,
        ?Template $block = null
    ): GridRepository
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($isAllowed);

        $repository = new GridRepository(
            $this->createStub(StateManager::class),
            $providerHandlerListing ?? $this->createStub(ProviderHandlerListing::class),
            $objectManager ?? $this->createStub(ObjectManagerInterface::class),
            new ActionListing($actions),
            new ActionAuthorization($authorization),
            $messageManager ?? $this->createStub(MessageManagerInterface::class),
            $readAuthorization ?? $this->createStub(ReadAuthorization::class),
            new StaticFilterMatcher()
        );

        if ($block === null) {
            $block = $this->createPartialMock(Template::class, []);
            $block->setData('save_acl_resource', 'Vendor_Module::save');
        }

        $viewModel = $this->createStub(ComponentViewModelInterface::class);
        $viewModel->method('getBlock')->willReturn($block);

        $component = $this->createStub(ComponentInterface::class);
        $component->method('getViewModel')->willReturn($viewModel);
        $repository->setComponent($component);

        return $repository;
    }
}
