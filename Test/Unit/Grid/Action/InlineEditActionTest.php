<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Action;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\Action\InlineEditAction;
use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerInterface;
use Loki\Components\Component\Component;
use Loki\AdminComponents\Form\Item\ItemValidatorInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class InlineEditActionTest extends TestCase
{
    public function testInlineEditableColumnIsSaved(): void
    {
        $item = new DataObject(['id' => 4, 'name' => 'old']);
        $providerHandler = $this->getProviderHandler($item, true);

        $this->execute($providerHandler, ['identifier' => '4', 'property' => 'name', 'value' => 'new']);

        $this->assertSame('new', $item->getData('name'));
    }

    public function testColumnWithoutInlineEditTemplateIsNotSaved(): void
    {
        $item = new DataObject(['id' => 4, 'entity_model' => 'Foo']);
        $providerHandler = $this->getProviderHandler($item, false);

        $this->execute($providerHandler, ['identifier' => 4, 'property' => 'entity_model', 'value' => 'Bar']);

        $this->assertSame('Foo', $item->getData('entity_model'));
    }

    public function testUnknownColumnIsNotSaved(): void
    {
        $item = new DataObject(['id' => 4]);
        $this->execute($this->getProviderHandler($item, false), ['identifier' => 4, 'property' => 'foo', 'value' => 'x']);

        $this->assertFalse($item->hasData('foo'));
    }

    public function testPrimaryKeyIsNotSaved(): void
    {
        $providerHandler = $this->createMock(ProviderHandlerInterface::class);
        $providerHandler->expects($this->never())->method('getItem');
        $providerHandler->expects($this->never())->method('saveItem');

        $this->execute($providerHandler, ['identifier' => 4, 'property' => 'id', 'value' => 1], ['id' => 'inline']);
    }

    public function testMissingItemIsNotSaved(): void
    {
        $this->execute(
            $this->getProviderHandler(new DataObject(), false),
            ['identifier' => 999, 'property' => 'name', 'value' => 'x']
        );
    }

    public function testHiddenActionsBlockInlineEdit(): void
    {
        $providerHandler = $this->createMock(ProviderHandlerInterface::class);
        $providerHandler->expects($this->never())->method('saveItem');

        $this->execute($providerHandler, ['identifier' => 4, 'property' => 'name', 'value' => 'x'], [], false);
    }

    public function testInvalidValueTypesAreIgnored(): void
    {
        $providerHandler = $this->createMock(ProviderHandlerInterface::class);
        $providerHandler->expects($this->never())->method('getItem');

        $this->execute($providerHandler, ['identifier' => [4], 'property' => 'name', 'value' => 'x']);
        $this->execute($providerHandler, ['identifier' => 4, 'property' => ['name'], 'value' => 'x']);
        $this->execute($providerHandler, ['identifier' => 4, 'property' => 'name', 'value' => ['x']]);
        $this->execute($providerHandler, ['identifier' => 4, 'property' => 'name']);
    }

    public function testInvalidItemIsNotSaved(): void
    {
        $item = new DataObject(['id' => 4, 'name' => 'old']);
        $validator = $this->createStub(ItemValidatorInterface::class);
        $validator->method('validate')->willReturn(['Name is invalid']);

        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('Name is invalid');

        $this->execute(
            $this->getProviderHandler($item, false),
            ['identifier' => 4, 'property' => 'name', 'value' => 'new'],
            itemValidators: [$validator],
            messageManager: $messageManager
        );
    }

    public function testEmptyValueIsNotSavedWhenTheColumnEditorIsRequired(): void
    {
        $item = new DataObject(['id' => 4, 'name' => 'old']);
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('Name: This is a required field.');

        $this->execute(
            $this->getProviderHandler($item, false),
            ['identifier' => 4, 'property' => 'name', 'value' => ''],
            messageManager: $messageManager,
            editors: ['name' => ['editorType' => 'text', 'validation' => ['required-entry' => true]]]
        );

        $this->assertSame('old', $item->getData('name'));
    }

    public function testFilledValueIsSavedWhenTheColumnEditorIsRequired(): void
    {
        $item = new DataObject(['id' => 4, 'name' => 'old']);

        $this->execute(
            $this->getProviderHandler($item, true),
            ['identifier' => 4, 'property' => 'name', 'value' => 'new'],
            editors: ['name' => ['editorType' => 'text', 'validation' => ['required-entry' => true]]]
        );

        $this->assertSame('new', $item->getData('name'));
    }

    public function testEmptyValueIsSavedWhenTheColumnEditorHasNoRules(): void
    {
        $item = new DataObject(['id' => 4, 'name' => 'old']);

        $this->execute(
            $this->getProviderHandler($item, true),
            ['identifier' => 4, 'property' => 'name', 'value' => ''],
            editors: ['name' => ['editorType' => 'text']]
        );

        $this->assertSame('', $item->getData('name'));
    }

    private function getProviderHandler(DataObject $item, bool $expectSave): ProviderHandlerInterface
    {
        $providerHandler = $this->createMock(ProviderHandlerInterface::class);
        $providerHandler->method('getItem')->willReturn($item);
        $providerHandler->expects($expectSave ? $this->once() : $this->never())->method('saveItem');

        return $providerHandler;
    }

    private function execute(
        ProviderHandlerInterface $providerHandler,
        array $inlineEdit,
        array $templates = ['name' => 'inline', 'entity_model' => 'default'],
        bool $allowActions = true,
        array $itemValidators = [],
        ?ManagerInterface $messageManager = null,
        array $editors = []
    ): void {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData('item_validators', $itemValidators);

        $columns = [];
        foreach ($templates as $code => $template) {
            $columns[$code] = new Column(['code' => $code, 'cell_template' => $template, 'editor' => $editors[$code] ?? false]);
        }

        $viewModel = $this->createMock(GridViewModel::class);
        $viewModel->method('allowActions')->willReturn($allowActions);
        $viewModel->method('getBlock')->willReturn($block);
        $viewModel->method('getColumns')->willReturn($columns);
        $viewModel->method('getCellTemplate')->willReturnCallback(
            fn (DataObject $item, Column $column) => $column->getCellTemplate() === 'inline'
                ? InlineEditAction::INLINE_EDIT_TEMPLATE
                : 'Loki_AdminComponents::grid/cell/default.phtml'
        );

        $component = $this->createMock(Component::class);
        $component->method('getViewModel')->willReturn($viewModel);

        $repository = $this->createMock(GridRepository::class);
        $repository->method('getComponent')->willReturn($component);
        $repository->method('getPrimaryKey')->willReturn('id');
        $repository->method('getProviderHandler')->willReturn($providerHandler);
        $repository->method('getProvider')->willReturn(new \stdClass());
        $repository->method('getItem')->willReturnCallback(
            fn ($identifier) => $providerHandler->getItem(new \stdClass(), $identifier)
        );

        (new InlineEditAction($messageManager ?? $this->createStub(ManagerInterface::class)))->execute($repository, ['inline_edit' => $inlineEdit]);
    }
}
