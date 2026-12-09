<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Action;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\Action\ViewAction;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\Components\Component\Component;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\TestCase;

class ViewActionTest extends TestCase
{
    public function testSwitchActivatesTheViewAndReloadsTheState(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->once())->method('switchView')->with('ns', '_1')->willReturn(true);

        $viewModel = $this->createMock(GridViewModel::class);
        $viewModel->expects($this->once())->method('hydrateState');

        $this->execute($bookmarkLoader, $viewModel, ['action' => 'switch', 'identifier' => '_1']);
    }

    public function testSaveStoresTheLiveStateAsANewView(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->once())->method('saveView')->with('ns', 'My view', null)->willReturn('_2');

        $this->execute($bookmarkLoader, $this->createStub(GridViewModel::class), [
            'action' => 'save',
            'label' => 'My view',
        ]);
    }

    public function testDelete(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->once())->method('deleteView')->with('ns', '_1')->willReturn(false);

        $viewModel = $this->createMock(GridViewModel::class);
        $viewModel->expects($this->never())->method('hydrateState');

        $this->execute($bookmarkLoader, $viewModel, ['action' => 'delete', 'identifier' => '_1']);
    }

    public function testInvalidLabelShowsAnError(): void
    {
        $bookmarkLoader = $this->createStub(BookmarkLoader::class);
        $bookmarkLoader->method('saveView')->willThrowException(new \InvalidArgumentException('A view requires a label'));

        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('A view requires a label');

        $this->execute($bookmarkLoader, $this->createStub(GridViewModel::class), [
            'action' => 'save',
            'label' => '',
        ], $messageManager);
    }

    public function testInvalidPayloadsAreIgnored(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->never())->method($this->anything());

        $action = new ViewAction($bookmarkLoader, $this->createStub(ManagerInterface::class));
        $repository = $this->createStub(GridRepository::class);
        $repository->method('getNamespace')->willReturn('ns');

        $action->execute($repository, []);
        $action->execute($repository, ['view' => 'switch']);
        $action->execute($repository, ['view' => ['action' => ['switch'], 'identifier' => '_1']]);
        $action->execute($repository, ['view' => ['action' => 'unknown', 'identifier' => '_1']]);
    }

    private function execute(
        BookmarkLoader $bookmarkLoader,
        GridViewModel $viewModel,
        array $view,
        ?ManagerInterface $messageManager = null
    ): void {
        $component = $this->createStub(Component::class);
        $component->method('getViewModel')->willReturn($viewModel);

        $repository = $this->createStub(GridRepository::class);
        $repository->method('getNamespace')->willReturn('ns');
        $repository->method('getComponent')->willReturn($component);

        $action = new ViewAction($bookmarkLoader, $messageManager ?? $this->createStub(ManagerInterface::class));
        $action->execute($repository, ['view' => $view]);
    }
}
