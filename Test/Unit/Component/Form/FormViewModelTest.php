<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Component\Form;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\Switcher;
use Loki\AdminComponents\Form\Fieldset\Fieldset;
use Loki\AdminComponents\Form\Item\ItemResolver;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Util\JsPropertyResolver;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class FormViewModelTest extends TestCase
{
    public function testGetFieldsReturnsFieldsOfAllFieldsets(): void
    {
        $name = new Field(null, ['code' => 'name']);
        $content = new Field(null, ['code' => 'content', 'field_type' => 'editor']);
        $email = new Field(null, ['code' => 'email']);

        $viewModel = $this->createPartialMock(FormViewModel::class, ['getFieldsets']);
        $viewModel->expects($this->once())->method('getFieldsets')->willReturn([
            'base' => new Fieldset('base', 'Base', [$name, $content]),
            'contact' => new Fieldset('contact', 'Contact', [$email]),
        ]);

        $this->assertSame(
            ['name' => $name, 'content' => $content, 'email' => $email],
            $viewModel->getFields()
        );
    }

    public function testItemDataAllowlistExposesOnlyVisibilityForOmittedControllers(): void
    {
        $item = new DataObject([
            'entity_id' => 42,
            'name' => 'Foo',
            'password_hash' => 'secret',
            'extra' => 'bar',
        ]);

        $viewModel = $this->formViewModel($item, [
            new Field(null, ['code' => 'name']),
            new Field(null, [
                'code' => 'first',
                'depends' => ['propertyName' => 'password_hash', 'propertyValue' => 'secret'],
            ]),
            new Field(null, [
                'code' => 'second',
                'depends' => ['propertyName' => 'password_hash', 'propertyValue' => 'other'],
            ]),
            new Field(null, [
                'code' => 'third',
                'depends' => ['propertyName' => 'extra', 'propertyValue' => 'bar'],
            ]),
        ], [
            'additional_item_data' => ['extra'],
            'acl_resource' => 'Vendor_Module::edit',
            'js_data' => ['mode' => 'edit'],
        ]);

        $data = $viewModel->getJsData();
        $this->assertSame(['entity_id' => 42, 'name' => 'Foo', 'extra' => 'bar'], $data['item']);
        $this->assertSame(['first' => true, 'second' => false], $data['dependentFieldVisibility']);
        $this->assertSame('/admin/items/index', $data['indexUrl']);
        $this->assertSame('Vendor_Module::edit', $data['aclResource']);
        $this->assertSame('edit', $data['mode']);
    }

    public function testMissingItemReturnsEmptyItemAndVisibility(): void
    {
        $data = $this->formViewModel(null)->getJsData();

        $this->assertSame([], $data['item']);
        $this->assertSame([], $data['dependentFieldVisibility']);
        $this->assertEquals((object)[], $data['openFieldsets']);
    }

    public function testOpenFieldsetsFollowTheCollapsibleState(): void
    {
        $viewModel = $this->createPartialMock(FormViewModel::class, ['getFieldsets', 'getIndexUrl']);
        $repository = $this->createStub(FormRepository::class);
        $repository->method('getPrimaryKey')->willReturn('entity_id');
        $component = $this->createStub(ComponentInterface::class);
        $component->method('getRepository')->willReturn($repository);
        $component->method('getJsPropertyResolver')->willReturn(new JsPropertyResolver());
        $block = (new \ReflectionClass(Template::class))->newInstanceWithoutConstructor();
        $viewModel->setComponent($component);
        $viewModel->setBlock($block);
        $viewModel->expects($this->once())->method('getFieldsets')->willReturn([
            'base' => new Fieldset('base', 'Base', [new Field(null, ['code' => 'name'])]),
            'closed' => new Fieldset('closed', 'Closed', [], true, false),
            'opened' => new Fieldset('opened', 'Opened', [], true, true),
        ]);
        $resolver = $this->createStub(ItemResolver::class);
        $resolver->method('resolve')->willReturn(new DataObject(['name' => 'Foo']));
        (new \ReflectionProperty(FormViewModel::class, 'itemResolver'))->setValue($viewModel, $resolver);

        $this->assertEquals(
            (object)['base' => true, 'closed' => false, 'opened' => true],
            $viewModel->getJsData()['openFieldsets']
        );
    }

    public function testSwitchFieldValuesAreConvertedToBooleans(): void
    {
        $item = new DataObject([
            'entity_id' => '42',
            'name' => '0',
            'is_active' => '0',
            'is_required' => '1',
        ]);

        $viewModel = $this->formViewModel($item, [
            new Field(null, ['code' => 'name']),
            new Field(null, ['code' => 'is_active', 'field_type' => $this->createStub(Switcher::class)]),
            new Field(null, ['code' => 'is_required', 'field_type' => $this->createStub(Switcher::class)]),
        ]);

        $this->assertSame(
            ['entity_id' => '42', 'name' => '0', 'is_active' => false, 'is_required' => true],
            $viewModel->getJsData()['item']
        );
    }

    public function testSwitchFieldsWithAValueMapUseTheTrueValue(): void
    {
        $item = new DataObject(['entity_id' => '42', 'assistance' => '1', 'other' => '2']);
        $valueMap = ['true' => '2', 'false' => '1'];

        $viewModel = $this->formViewModel($item, [
            new Field(null, ['code' => 'assistance', 'field_type' => $this->createStub(Switcher::class), 'value_map' => $valueMap]),
            new Field(null, ['code' => 'other', 'field_type' => $this->createStub(Switcher::class), 'value_map' => $valueMap]),
        ]);

        $this->assertSame(
            ['entity_id' => '42', 'assistance' => false, 'other' => true],
            $viewModel->getJsData()['item']
        );
    }

    private function formViewModel(?DataObject $item, array $fields = [], array $blockData = []): FormViewModel
    {
        $repository = $this->createStub(FormRepository::class);
        $repository->method('getPrimaryKey')->willReturn('entity_id');
        $component = $this->createStub(ComponentInterface::class);
        $component->method('getRepository')->willReturn($repository);
        $component->method('getJsPropertyResolver')->willReturn(new JsPropertyResolver());
        $block = (new \ReflectionClass(Template::class))->newInstanceWithoutConstructor();
        $block->setData($blockData);

        $viewModel = $this->createPartialMock(FormViewModel::class, ['getFieldsets', 'getIndexUrl']);
        $viewModel->setComponent($component);
        $viewModel->setBlock($block);
        $viewModel->expects($item === null ? $this->never() : $this->once())
            ->method('getFieldsets')->willReturn([new Fieldset('base', 'Base', $fields)]);
        $viewModel->method('getIndexUrl')->willReturn('/admin/items/index');

        $resolver = $this->createMock(ItemResolver::class);
        $resolver->expects($this->once())->method('resolve')->with($repository, $block)->willReturn($item);
        (new \ReflectionProperty(FormViewModel::class, 'itemResolver'))->setValue($viewModel, $resolver);

        return $viewModel;
    }
}
