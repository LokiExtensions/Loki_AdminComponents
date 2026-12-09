<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\ListingDefinition;
use PHPUnit\Framework\TestCase;

class ListingDefinitionTest extends TestCase
{
    public function testInlineEditRequiresAnEnabledEditorWithASaveUrl(): void
    {
        $this->assertFalse((new ListingDefinition('ns', 'id'))->isInlineEditEnabled());
        $this->assertFalse((new ListingDefinition('ns', 'id', editorConfig: ['enabled' => true]))->isInlineEditEnabled());

        $definition = new ListingDefinition('ns', 'id', editorConfig: [
            'enabled' => true,
            'clientConfig' => ['saveUrl' => 'https://example.com/admin/cms/page/inlineEdit/'],
        ]);

        $this->assertTrue($definition->isInlineEditEnabled());
        $this->assertSame('https://example.com/admin/cms/page/inlineEdit/', $definition->getInlineEditSaveUrl());
    }

    public function testEditableColumnNamesAreTheColumnsWithAnEditor(): void
    {
        $definition = new ListingDefinition('ns', 'page_id', columns: [
            'page_id' => ['code' => 'page_id', 'editor' => false],
            'title' => ['code' => 'title', 'editor' => ['editorType' => 'text']],
            'is_active' => ['code' => 'is_active', 'editor' => ['editorType' => 'select']],
        ]);

        $this->assertSame(['title', 'is_active'], $definition->getEditableColumnNames());
        $this->assertSame(['code' => 'title', 'editor' => ['editorType' => 'text']], $definition->getColumn('title'));
        $this->assertNull($definition->getColumn('unknown'));
    }
}
