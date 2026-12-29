<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Form\Fieldset\FieldsetsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Form\Fieldset\Fieldset;
use Loki\AdminComponents\Form\Fieldset\FieldsetFactory;
use Loki\AdminComponents\Form\Fieldset\FieldsetsResolver\UiComponentFieldsetsResolver;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\UiComponent\FormDefinition;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class UiComponentEditorConfigTest extends TestCase
{
    public function testEditorSettingsOfTheDefinitionReachTheField(): void
    {
        $editorConfig = ['wysiwygConfigData' => ['is_pagebuilder_enabled' => false]];
        $definition = $this->createMock(FormDefinition::class);
        $definition->method('getFieldsets')->willReturn([]);
        $definition->method('getFields')->willReturn([[
            'code' => 'content',
            'fieldset' => 'base',
            'sort_order' => 1,
            'editor_config' => $editorConfig,
        ]]);
        $handler = $this->createMock(UiFormHandler::class);
        $handler->method('getDefinition')->willReturn($definition);
        $repository = $this->createMock(FormRepository::class);
        $repository->method('getProviderHandler')->willReturn($handler);
        $repository->method('getProvider')->willReturn(new \stdClass());
        $fieldsetFactory = $this->createMock(FieldsetFactory::class);
        $fieldsetFactory->method('create')->willReturn($this->createMock(Fieldset::class));
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($this->createMock(Template::class));
        $fieldFactory = $this->createMock(FieldFactory::class);
        $fieldFactory->expects(self::once())->method('create')->with(
            self::anything(),
            self::callback(static fn (array $data): bool => $data['editor_config'] === $editorConfig)
        )->willReturn($this->createMock(Field::class));

        (new UiComponentFieldsetsResolver($fieldsetFactory, $fieldFactory, $layout))->resolve($repository);
    }
}
