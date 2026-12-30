<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\ViewModel\Form\Field;

use Loki\AdminComponents\ViewModel\Form\Field\NativeEditor;
use Magento\Framework\Module\Manager;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

#[AppArea('adminhtml')]
class NativeEditorTest extends AbstractBackendController
{
    public function testDisabledEditorDependenciesUseAValueBoundNativeTextarea(): void
    {
        foreach (['Magento_Cms', 'Magento_Widget', 'Magento_Variable'] as $disabledModule) {
            $moduleManager = $this->createMock(Manager::class);
            $moduleManager->method('isEnabled')->willReturnCallback(
                static fn (string $module): bool => $module !== $disabledModule
            );
            $editor = Bootstrap::getObjectManager()->create(NativeEditor::class, [
                'moduleManager' => $moduleManager,
            ]);

            $config = $editor->getConfig('loki_content');

            self::assertSame('loki_content', $config['name']);
            self::assertSame('Magento_Ui/js/form/element/textarea', $config['component']);
            self::assertSame('ui/form/field', $config['template']);
            self::assertArrayNotHasKey('content', $config);
            self::assertArrayNotHasKey('wysiwygId', $config);
            self::assertArrayNotHasKey('wysiwygConfigData', $config);
            self::assertArrayNotHasKey('extends', $config);
        }
    }

    #[Config('cms/pagebuilder/enabled', '0')]
    public function testDisabledPageBuilderUsesNativeEditorHtmlAndDefinition(): void
    {
        $editor = Bootstrap::getObjectManager()->create(NativeEditor::class);
        $config = $editor->getConfig('loki_content');

        self::assertSame('loki_content', $config['name']);
        self::assertSame('Magento_Ui/js/form/element/wysiwyg', $config['component']);
        self::assertSame('ui/content/content', $config['elementTmpl']);
        self::assertSame('loki_content_loki_content', $config['wysiwygId']);
        self::assertStringContainsString('<textarea', $config['content']);
        self::assertStringContainsString('id="' . $config['wysiwygId'] . '"', $config['content']);
        self::assertArrayNotHasKey('extends', $config);
        self::assertNotSame($config['wysiwygId'], $editor->getConfig('loki_summary')['wysiwygId']);
    }

    #[Config('cms/pagebuilder/enabled', '1')]
    public function testFieldWithPageBuilderDisabledKeepsThePlainNativeEditor(): void
    {
        $config = Bootstrap::getObjectManager()->create(NativeEditor::class)->getConfig('loki_content', [
            'wysiwygConfigData' => ['is_pagebuilder_enabled' => false],
        ]);

        self::assertSame('Magento_Ui/js/form/element/wysiwyg', $config['component']);
    }

    #[Config('cms/pagebuilder/enabled', '1')]
    public function testEnabledPageBuilderSuppliesItsNativeComponentAndStageConfiguration(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager->get(Manager::class)->isEnabled('Magento_PageBuilder')) {
            self::markTestSkipped('Magento_PageBuilder is not enabled in this test installation.');
        }

        $config = $objectManager->create(NativeEditor::class)->getConfig('loki_content');

        self::assertSame('Magento_PageBuilder/js/form/element/wysiwyg', $config['component']);
        self::assertSame('Magento_PageBuilder/form/element/wysiwyg', $config['elementTmpl']);
        self::assertTrue($config['wysiwygConfigData']['pagebuilder_button']);
        self::assertArrayHasKey('pagebuilder_content_snapshot', $config['wysiwygConfigData']);
        self::assertNotEmpty($config['wysiwygConfigData']['content_types']);
        self::assertSame('', $config['content']);
        self::assertSame('loki_content_loki_content', $config['wysiwygId']);
    }

    public function testOptionalEditorHasNoRequiredEntryRule(): void
    {
        $config = Bootstrap::getObjectManager()->create(NativeEditor::class)->getConfig('loki_content', [], false);

        self::assertArrayNotHasKey('required-entry', $config['validation'] ?? []);
    }

    public function testRequiredEditorHasTheRequiredEntryRule(): void
    {
        $config = Bootstrap::getObjectManager()->create(NativeEditor::class)->getConfig('loki_content', [], true);

        self::assertTrue($config['validation']['required-entry']);
    }
}
