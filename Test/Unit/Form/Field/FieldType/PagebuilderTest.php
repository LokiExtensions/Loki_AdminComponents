<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\Pagebuilder;
use PHPUnit\Framework\TestCase;

class PagebuilderTest extends TestCase
{
    public function testPageBuilderFieldsAllowHtmlWithoutAnExplicitFlag(): void
    {
        $field = new Field(null, ['field_type' => new Pagebuilder()]);

        self::assertTrue($field->allowHtml());
    }

    public function testPageBuilderKeepsItsTemplateAlias(): void
    {
        self::assertSame(
            'Loki_AdminComponents::form/field_type/pagebuilder.phtml',
            (new Pagebuilder())->getTemplate()
        );
    }
}
