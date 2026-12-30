<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Form\Field;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class FieldTypeTemplateTest extends TestCase
{
    /**
     * @dataProvider getFieldTypes
     */
    public function testFieldElementHasTheIdOfItsLabel(string $fieldType, string $tagName): void
    {
        $field = $this->createField($fieldType);
        $html = $this->render($field, $fieldType);

        $domId = $field->getDomId();
        $this->assertStringEndsWith('example-code', $domId);
        $this->assertMatchesRegularExpression(
            '/<' . $tagName . '\s[^>]*id="' . preg_quote($domId, '/') . '"/',
            $html,
            'The label of the field points to this ID'
        );
    }

    public function testSwitchHasTheIdOfItsLabelAndAnAccessibleNameFromItsDescription(): void
    {
        $field = $this->createField('switch');
        $field->setData('description', 'Merge "existing" <b>synonyms</b>');

        $html = $this->render($field, 'switch');

        $this->assertMatchesRegularExpression(
            '/<input\s[^>]*type="checkbox"[^>]*\sid="' . preg_quote($field->getDomId(), '/') . '"/',
            $html
        );
        $this->assertSame(1, preg_match('/<input\s[^>]*aria-label="([^"]*)"/', $html, $match));
        $this->assertSame('Merge "existing" <b>synonyms</b>', html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5));
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testSwitchFallsBackToTheLabelAsAccessibleName(): void
    {
        $html = $this->render($this->createField('switch'), 'switch');

        $this->assertMatchesRegularExpression('/<input\s[^>]*aria-label="Example"/', $html);
    }

    public function testMultiselectAllowsMultipleOptions(): void
    {
        $multiselectHtml = $this->render($this->createField('multiselect'), 'select');
        $selectHtml = $this->render($this->createField('select'), 'select');

        $this->assertMatchesRegularExpression('/<select\s[^>]*\smultiple[\s>]/', $multiselectHtml);
        $this->assertDoesNotMatchRegularExpression('/<select\s[^>]*\smultiple[\s>]/', $selectHtml);
    }

    /**
     * @dataProvider getFieldTypes
     */
    public function testRequiredFieldElementHasRequiredAttribute(string $fieldType, string $tagName): void
    {
        $requiredHtml = $this->render($this->createField($fieldType, true), $fieldType);
        $optionalHtml = $this->render($this->createField($fieldType), $fieldType);

        $this->assertMatchesRegularExpression('/<' . $tagName . '\s[^>]*\srequired(=""|[\s>])/', $requiredHtml);
        $this->assertDoesNotMatchRegularExpression('/<' . $tagName . '\s[^>]*\srequired(=""|[\s>])/', $optionalHtml);
    }

    public function testRequiredFromToFieldHasRequiredAttributeOnBothInputs(): void
    {
        $requiredHtml = $this->render($this->createField('from_to', true), 'from_to');
        $optionalHtml = $this->render($this->createField('from_to'), 'from_to');

        $this->assertSame(2, preg_match_all('/<input\s[^>]*\srequired(=""|[\s>])/', $requiredHtml));
        $this->assertSame(0, preg_match_all('/<input\s[^>]*\srequired(=""|[\s>])/', $optionalHtml));
    }

    public function testComboboxRendersAnAccessibleComboboxWithEscapedOptions(): void
    {
        $field = $this->createField('combobox', true);
        $field->setData('options', new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['value' => '', 'label' => ''],
                    ['value' => 'a"b', 'label' => '<img src=x onerror=alert(1)></data><script>alert(2)</script>'],
                ];
            }
        });

        $html = $this->render($field, 'combobox');
        $domId = $field->getDomId();

        $this->assertMatchesRegularExpression('/<input\s[^>]*role="combobox"/', $html);
        $this->assertStringContainsString('aria-controls="' . $domId . '-listbox"', $html);
        $this->assertMatchesRegularExpression('/<ul\s[^>]*id="' . preg_quote($domId, '/') . '-listbox"[^>]*role="listbox"/', $html);
        $this->assertMatchesRegularExpression('/<input\s[^>]*type="hidden"[^>]*name="example_code"[^>]*data-name="example_code"/', $html);
        $this->assertStringContainsString('x-data="LokiAdminFormComboboxComponent"', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('x-html', $html);

        $this->assertSame(1, preg_match('/<data hidden x-ref="options"[^>]*>(.*?)<\/data>/s', $html, $match));
        $this->assertSame(
            [['value' => 'a"b', 'label' => '<img src=x onerror=alert(1)></data><script>alert(2)</script>', 'group' => '']],
            json_decode($match[1], true)
        );
    }

    public static function getFieldTypes(): array
    {
        return [
            'input' => ['input', 'input'],
            'textarea' => ['textarea', 'textarea'],
            'select' => ['select', 'select'],
            'combobox' => ['combobox', 'input'],
        ];
    }

    private function createField(string $fieldType, bool $required = false): Field
    {
        return ObjectManager::getInstance()->get(FieldFactory::class)->createWithBlock([
            'code' => 'example_code',
            'label' => 'Example',
            'field_type' => $fieldType,
            'required' => $required,
        ]);
    }

    private function render(Field $field, string $template): string
    {
        $layout = ObjectManager::getInstance()->get(LayoutInterface::class);
        $block = $layout->createBlock(
            Template::class,
            'loki-admin-components.test.field.' . uniqid(),
            ['data' => [
                'template' => 'Loki_AdminComponents::form/field_type/' . $template . '.phtml',
                'field' => $field,
            ]]
        );
        $block->assign('css', fn (string $cssClass = '', string $default = '') => $cssClass);

        return $block->toHtml();
    }
}
