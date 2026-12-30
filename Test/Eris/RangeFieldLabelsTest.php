<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use DOMDocument;
use DOMXPath;
use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\Input;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

final class RangeFieldLabelsTest extends TestCase
{
    use TestTrait;

    public function testBothEndpointsHaveEscapedFieldQualifiedAssociatedLabels(): void
    {
        $this->forAll(
            Generators::seq(Generators::elements('Price', 'Date', 'A', '9', ' ', '-', 'é')),
            Generators::elements(
                '',
                '<script>alert("label")</script>',
                '<img src=x onerror="alert(1)">',
                '</span></label><input id="injected"><label><span>',
                '&lt;em&gt;quoted & "double" \'single\'',
                '%1 & %2'
            ),
            Generators::nat()
        )->then(function (array $parts, string $hostileText, int $suffix): void {
            $label = 'Field ' . implode('', $parts) . $hostileText;
            $code = 'range_' . $suffix;
            $html = $this->renderRange($label, $code);
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                self::assertTrue($document->loadHTML(
                    '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'
                    . $html . '</body></html>'
                ));
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            $xpath = new DOMXPath($document);
            self::assertSame(2, $xpath->query('//input')->length);
            self::assertSame(2, $xpath->query('//label')->length);
            self::assertSame(0, $xpath->query('//script | //img')->length);

            $ids = [];
            foreach (['from' => 'From ', 'to' => 'To '] as $endpoint => $prefix) {
                $inputs = $xpath->query('//input[@data-name="' . $code . '.' . $endpoint . '"]');
                self::assertSame(1, $inputs->length);
                $id = $inputs->item(0)->getAttribute('id');
                self::assertNotSame('', $id);
                $ids[] = $id;
                $labels = $xpath->query('//label[@for="' . $id . '"]');
                self::assertSame(1, $labels->length);
                $spans = $xpath->query('./span', $labels->item(0));
                self::assertSame(1, $spans->length);
                self::assertSame(
                    $prefix . html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    $spans->item(0)->textContent
                );
                self::assertSame(0, $xpath->query('./*', $spans->item(0))->length);
            }
            self::assertNotSame($ids[0], $ids[1]);
        });
    }

    private function renderRange(string $label, string $code): string
    {
        $block = $this->getMockBuilder(Template::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $fieldType = new class extends Input {
            public function getMaximumLength(): int
            {
                return 255;
            }
        };
        $field = new Field($block, [
            'label' => $label,
            'code' => $code,
            'scope' => 'filters',
            'field_type' => $fieldType,
        ]);
        $block->setData('field', $field);
        $block->setData('placeholder', '');
        $escaper = new Escaper();
        $css = static fn (string $classes, string $scope): string => $classes;

        ob_start();
        try {
            require dirname(__DIR__, 2) . '/view/adminhtml/templates/form/field_type/from_to.phtml';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
