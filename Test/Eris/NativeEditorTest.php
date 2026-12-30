<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\ViewModel\Form\Field\NativeEditor;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Form\Element\Wysiwyg;
use PHPUnit\Framework\TestCase;

class NativeEditorTest extends TestCase
{
    use TestTrait;

    public function testNativeHtmlAndNestedConfigurationArePreserved(): void
    {
        $this->forAll(Generators::string())->then(function (string $content): void {
            $native = [
                'content' => $content,
                'wysiwygId' => 'native_content',
                'wysiwygConfigData' => ['custom' => ['value' => $content]],
            ];
            $component = $this->createMock(Wysiwyg::class);
            $component->method('getJsConfig')->willReturn([
                'extends' => 'unregistered_namespace',
                'component' => 'Magento_Ui/js/form/element/wysiwyg',
            ]);
            $component->method('getConfiguration')->willReturn($native);
            $factory = $this->createMock(UiComponentFactory::class);
            $factory->method('create')->willReturn($component);
            $contextFactory = $this->createMock(ContextFactory::class);
            $contextFactory->method('create')->willReturn($this->createMock(ContextInterface::class));

            $moduleManager = $this->createMock(Manager::class);
            $moduleManager->method('isEnabled')->willReturn(true);
            $result = (new NativeEditor($factory, $contextFactory, $moduleManager))->getConfig('content');

            self::assertSame($native, array_intersect_key($result, $native));
            self::assertArrayNotHasKey('extends', $result);
        });
    }
}
