<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Form\Action;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\AdminComponents\Exception\FormValidationException;
use Loki\AdminComponents\Form\Action\SaveAction;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerInterface;
use Loki\Components\Component\ComponentInterface;
use Magento\Framework\DataObject;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class ConditionalRequiredFieldTest extends TestCase
{
    #[DataProvider('dependencyStates')]
    public function testLayoutDependencyGovernsSave(string $mode, string $detail, bool $shouldSave): void
    {
        $om = Bootstrap::getObjectManager();
        $layout = $om->create(LayoutInterface::class);
        $layout->getUpdate()->addHandle('loki_admincomponents_test_conditional_required');
        $layout->getUpdate()->addUpdate(<<<'XML'
            <block xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                   name="conditional.form" class="Magento\Framework\View\Element\Template">
                <arguments>
                    <argument name="fields" xsi:type="array">
                        <item name="mode" xsi:type="array"/>
                        <item name="detail" xsi:type="array">
                            <item name="required" xsi:type="boolean">true</item>
                            <item name="depends" xsi:type="array">
                                <item name="propertyName" xsi:type="string">mode</item>
                                <item name="propertyValue" xsi:type="string">custom</item>
                            </item>
                        </item>
                    </argument>
                </arguments>
            </block>
            XML);
        $layout->generateXml();
        $layout->generateElements();
        $block = $layout->getBlock('conditional.form');
        self::assertNotFalse($block);

        $viewModel = $om->create(FormViewModel::class);
        $component = $this->createStub(ComponentInterface::class);
        $repository = $this->createStub(FormRepository::class);
        $component->method('getViewModel')->willReturn($viewModel);
        $component->method('getRepository')->willReturn($repository);
        $viewModel->setComponent($component);
        $viewModel->setBlock($block);
        $repository->method('getComponent')->willReturn($component);
        $provider = new \stdClass();
        $repository->method('getProvider')->willReturn($provider);
        $repository->method('getResourceModel')->willReturn(null);
        $item = new DataObject();
        $repository->method('getItemFromData')->willReturn($item);

        $fieldsets = $viewModel->getFieldsets();
        self::assertArrayHasKey('base', $fieldsets);
        $fields = [];
        foreach ($fieldsets['base']->getFields() as $field) {
            $fields[$field->getCode()] = $field;
        }
        self::assertArrayHasKey('mode', $fields);
        self::assertArrayHasKey('detail', $fields);
        self::assertTrue($fields['detail']->isRequired());
        self::assertSame(['propertyName' => 'mode', 'propertyValue' => 'custom'], $fields['detail']->getData('depends'));

        $handler = $this->createMock(ProviderHandlerInterface::class);
        $handler->expects($shouldSave ? $this->once() : $this->never())
            ->method('saveItem')
            ->with($this->identicalTo($provider), $this->identicalTo($item));
        $repository->method('getProviderHandler')->willReturn($handler);
        if (!$shouldSave) {
            $this->expectException(FormValidationException::class);
        }

        $om->create(SaveAction::class)->execute($repository, [
            'item' => ['mode' => $mode, 'detail' => $detail, 'visible' => false],
        ]);
        self::assertSame(['mode' => $mode, 'detail' => $detail], $item->getData());
    }

    public static function dependencyStates(): array
    {
        return [
            'inactive and empty' => ['automatic', '', true],
            'active and empty despite submitted visibility flag' => ['custom', '', false],
            'active and populated' => ['custom', 'Configured value', true],
        ];
    }
}
