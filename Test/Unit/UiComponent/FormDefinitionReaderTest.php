<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\FormDefinitionReader;
use Loki\AdminComponents\UiComponent\OptionsNormalizer;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use PHPUnit\Framework\TestCase;

final class FormDefinitionReaderTest extends TestCase
{
    public function testTheInitialValueOfACoreFieldBecomesItsDefault(): void
    {
        $definition = $this->read([
            'website_ids.7' => ['formElement' => 'checkbox', 'dataScope' => 'website_ids.7', 'value' => '7',
                'valueMap' => ['true' => '7', 'false' => '0']],
        ]);

        $field = $definition->getFields()['website_ids__7'];
        self::assertSame('7', $field['default']);
        self::assertSame('7', $definition->extractValues([])['website_ids__7']);
    }

    public function testAnExplicitDefaultWinsOverTheInitialValue(): void
    {
        $definition = $this->read([
            'status' => ['formElement' => 'input', 'dataScope' => 'status', 'default' => '1', 'value' => '2'],
        ]);

        self::assertSame('1', $definition->getFields()['status']['default']);
    }

    public function testStoredDataWinsOverTheInitialValue(): void
    {
        $definition = $this->read([
            'website_ids.7' => ['formElement' => 'checkbox', 'dataScope' => 'website_ids.7', 'value' => '7'],
        ]);

        self::assertSame('0', $definition->extractValues(['website_ids' => ['7' => '0']])['website_ids__7']);
    }

    public function testAFieldWithoutAnInitialValueHasNoDefault(): void
    {
        $definition = $this->read(['name' => ['formElement' => 'input', 'dataScope' => 'name']]);

        self::assertArrayNotHasKey('default', $definition->getFields()['name']);
    }

    public function testAFieldWithAServiceTemplateOffersTheDefaultValueOfTheParentScope(): void
    {
        $definition = $this->read([
            'meta_title' => [
                'formElement' => 'input',
                'dataScope' => 'meta_title',
                'scopeLabel' => '[STORE VIEW]',
                'service' => ['template' => 'ui/form/element/helper/service'],
                'disabled' => true,
            ],
        ]);

        $field = $definition->getFields()['meta_title'];
        self::assertTrue($field['has_service']);
        self::assertTrue($field['use_default']);
        self::assertFalse($field['disabled']);
        self::assertSame('[STORE VIEW]', $field['scope_label']);
        self::assertSame('meta_title', $field['use_default_name']);
    }

    public function testAnEditableServiceFieldDoesNotUseTheDefaultValue(): void
    {
        $definition = $this->read([
            'name' => [
                'formElement' => 'input',
                'dataScope' => 'name',
                'service' => ['template' => 'ui/form/element/helper/service'],
            ],
        ]);

        self::assertTrue($definition->getFields()['name']['has_service']);
        self::assertFalse($definition->getFields()['name']['use_default']);
    }

    public function testADisabledFieldWithoutAServiceStaysDisabled(): void
    {
        $definition = $this->read(['sku' => ['formElement' => 'input', 'dataScope' => 'sku', 'disabled' => true]]);

        $field = $definition->getFields()['sku'];
        self::assertTrue($field['disabled']);
        self::assertFalse($field['has_service']);
        self::assertFalse($field['use_default']);
        self::assertSame('', $field['use_default_name']);
    }

    /**
     * @param array<string, array> $fieldConfigs UI component field configuration by field name
     */
    private function read(array $fieldConfigs): \Loki\AdminComponents\UiComponent\FormDefinition
    {
        $children = [];
        foreach ($fieldConfigs as $name => $config) {
            $field = $this->createStub(Field::class);
            $field->method('getName')->willReturn((string)$name);
            $field->method('getChildComponents')->willReturn([]);
            $field->method('getData')->willReturnCallback(
                static fn (?string $key = null) => $key === 'config' ? $config : null
            );
            $children[] = $field;
        }

        $dataProvider = $this->createStub(DataProviderInterface::class);
        $dataProvider->method('getConfigData')->willReturn([]);
        $dataProvider->method('getPrimaryFieldName')->willReturn('entity_id');
        $dataProvider->method('getRequestFieldName')->willReturn('id');
        $context = $this->createStub(ContextInterface::class);
        $context->method('getDataProvider')->willReturn($dataProvider);

        $form = $this->createStub(UiComponentInterface::class);
        $form->method('getName')->willReturn('example_form');
        $form->method('getContext')->willReturn($context);
        $form->method('getChildComponents')->willReturn($children);
        $form->method('getData')->willReturn(null);

        $reader = new FormDefinitionReader(
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(OptionsNormalizer::class),
            $this->createStub(AuthorizationInterface::class)
        );

        return $reader->read($form);
    }
}
