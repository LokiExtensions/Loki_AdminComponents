<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ViewModel\Form\Field;

use Loki\AdminComponents\ViewModel\Form\Field\NativeEditor;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Form\Element\Textarea;
use Magento\Ui\Component\Form\Element\Wysiwyg;
use PHPUnit\Framework\TestCase;

class NativeEditorTest extends TestCase
{
    public function testNativeConfigurationOverridesDefinitionWithoutRewritingContent(): void
    {
        $context = $this->createMock(ContextInterface::class);
        $contextFactory = $this->createMock(ContextFactory::class);
        $contextFactory->expects(self::once())->method('create')
            ->with(['namespace' => 'cms_content'])->willReturn($context);
        $component = $this->createMock(Wysiwyg::class);
        $component->expects(self::once())->method('prepare');
        $component->method('getJsConfig')->with($component)->willReturn([
            'component' => 'Magento_Ui/js/form/element/wysiwyg',
            'extends' => 'cms_content',
            'customDefinitionSetting' => true,
        ]);
        $native = [
            'component' => 'Magento_PageBuilder/js/form/element/wysiwyg',
            'content' => '<textarea>{{media url="image.jpg"}}</textarea><script>native();</script>',
            'wysiwygId' => 'cms_content_cms_content',
            'wysiwygConfigData' => ['pagebuilder_button' => true, 'stage' => ['url' => '/native']],
            'elementTmpl' => 'Magento_PageBuilder/form/element/wysiwyg',
        ];
        $component->method('getConfiguration')->willReturn($native);
        $factory = $this->createMock(UiComponentFactory::class);
        $factory->expects(self::once())->method('create')->with(
            'cms_content',
            Wysiwyg::NAME,
            [
                'context' => $context,
                'config' => ['wysiwyg' => true],
                'data' => ['config' => ['wysiwyg' => true]],
            ]
        )->willReturn($component);

        $moduleManager = $this->createMock(Manager::class);
        $moduleManager->method('isEnabled')->willReturn(true);
        $result = (new NativeEditor($factory, $contextFactory, $moduleManager))->getConfig('cms_content');

        self::assertSame($native, array_intersect_key($result, $native));
        self::assertSame('cms_content', $result['name']);
        self::assertTrue($result['customDefinitionSetting']);
        self::assertArrayNotHasKey('extends', $result);
    }

    public function testFieldEditorSettingsReachTheNativeComponent(): void
    {
        $contextFactory = $this->createMock(ContextFactory::class);
        $contextFactory->method('create')->willReturn($this->createMock(ContextInterface::class));
        $component = $this->createMock(Wysiwyg::class);
        $component->method('getJsConfig')->willReturn([]);
        $component->method('getConfiguration')->willReturn([]);
        $expected = ['wysiwyg' => true, 'wysiwygConfigData' => ['is_pagebuilder_enabled' => false]];
        $factory = $this->createMock(UiComponentFactory::class);
        $factory->expects(self::once())->method('create')->with(
            'content',
            Wysiwyg::NAME,
            self::callback(static fn (array $arguments): bool => $arguments['config'] === $expected
                && $arguments['data']['config'] === $expected)
        )->willReturn($component);
        $moduleManager = $this->createMock(Manager::class);
        $moduleManager->method('isEnabled')->willReturn(true);

        (new NativeEditor($factory, $contextFactory, $moduleManager))->getConfig('content', [
            'wysiwygConfigData' => ['is_pagebuilder_enabled' => false],
            'label' => 'Ignored',
        ]);
    }

    public function testEachDisabledEditorDependencyUsesTheNativeTextareaDefinition(): void
    {
        foreach (['Magento_Cms', 'Magento_Widget', 'Magento_Variable'] as $disabledModule) {
            $moduleManager = $this->createMock(Manager::class);
            $moduleManager->method('isEnabled')->willReturnCallback(
                static fn (string $module): bool => $module !== $disabledModule
            );
            $context = $this->createMock(ContextInterface::class);
            $contextFactory = $this->createMock(ContextFactory::class);
            $contextFactory->method('create')->with(['namespace' => 'content'])->willReturn($context);
            $component = $this->createMock(Textarea::class);
            $component->expects(self::once())->method('prepare');
            $component->method('getJsConfig')->willReturn([
                'component' => 'Magento_Ui/js/form/element/textarea',
                'extends' => 'content',
            ]);
            $component->method('getConfiguration')->willReturn(['template' => 'ui/form/field']);
            $factory = $this->createMock(UiComponentFactory::class);
            $factory->expects(self::once())->method('create')->with(
                'content',
                Textarea::NAME,
                [
                    'context' => $context,
                    'config' => [],
                    'data' => ['config' => []],
                ]
            )->willReturn($component);

            $result = (new NativeEditor($factory, $contextFactory, $moduleManager))->getConfig('content');

            self::assertSame([
                'component' => 'Magento_Ui/js/form/element/textarea',
                'template' => 'ui/form/field',
                'name' => 'content',
            ], $result, $disabledModule);
        }
    }

    public function testOptionalEditorHasNoRequiredEntryRule(): void
    {
        $config = $this->getConfigWithValidation(['validate-wysiwyg-content-characters' => true], false);

        self::assertSame(['validate-wysiwyg-content-characters' => true], $config['validation']);
    }

    public function testOptionalEditorDropsAnInheritedRequiredEntryRule(): void
    {
        $config = $this->getConfigWithValidation(['required-entry' => true, 'validate-wysiwyg-content-characters' => true], false);

        self::assertArrayNotHasKey('required-entry', $config['validation']);
        self::assertTrue($config['validation']['validate-wysiwyg-content-characters']);
    }

    public function testRequiredEditorHasTheRequiredEntryRule(): void
    {
        $config = $this->getConfigWithValidation(['validate-wysiwyg-content-characters' => true], true);

        self::assertTrue($config['validation']['required-entry']);
        self::assertTrue($config['validation']['validate-wysiwyg-content-characters']);
    }

    public function testRequiredEditorWithoutOtherRulesHasTheRequiredEntryRule(): void
    {
        $config = $this->getConfigWithValidation(null, true);

        self::assertSame(['required-entry' => true], $config['validation']);
    }

    public function testOptionalEditorWithoutOtherRulesHasNoValidationRules(): void
    {
        $config = $this->getConfigWithValidation(null, false);

        self::assertEmpty($config['validation'] ?? []);
        self::assertArrayNotHasKey('required-entry', $config['validation'] ?? []);
    }

    private function getConfigWithValidation(?array $validation, bool $required): array
    {
        $contextFactory = $this->createMock(ContextFactory::class);
        $contextFactory->method('create')->willReturn($this->createMock(ContextInterface::class));
        $component = $this->createMock(Wysiwyg::class);
        $component->method('getJsConfig')->willReturn([]);
        $component->method('getConfiguration')->willReturn($validation === null ? [] : ['validation' => $validation]);
        $factory = $this->createMock(UiComponentFactory::class);
        $factory->method('create')->willReturn($component);
        $moduleManager = $this->createMock(Manager::class);
        $moduleManager->method('isEnabled')->willReturn(true);

        return (new NativeEditor($factory, $contextFactory, $moduleManager))
            ->getConfig('content', [], $required);
    }
}
