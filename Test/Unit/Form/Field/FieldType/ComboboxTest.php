<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\Combobox;
use Loki\AdminComponents\Form\Field\FieldType\Select;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

class ComboboxTest extends TestCase
{
    public function testCombobox(): void
    {
        $combobox = new Combobox($this->createStub(ObjectManagerInterface::class));

        $this->assertInstanceOf(Select::class, $combobox);
        $this->assertSame('Loki_AdminComponents::form/field_type/combobox.phtml', $combobox->getTemplate());
    }

    public function testFlatOptionsWithoutField(): void
    {
        $combobox = new Combobox($this->createStub(ObjectManagerInterface::class));

        $this->assertSame([], $combobox->getFlatOptions());
        $this->assertSame('[]', $combobox->getJsonOptions());
    }

    public function testFlatOptionsWithInvalidOptionSource(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn(new \stdClass());

        $combobox = new Combobox($objectManager);
        $combobox->setField(new Field(null, ['options' => 'Foo\\Bar']));

        $this->assertSame([], $combobox->getFlatOptions());
    }

    public function testFlatOptionsFlattensGroupsAndCastsToStrings(): void
    {
        $combobox = $this->createCombobox([
            ['value' => '', 'label' => ''],
            ['value' => 1, 'label' => new Phrase('First')],
            ['value' => 'second', 'label' => ' Second '],
            ['value' => 'no_label'],
            [
                'label' => 'Group',
                'value' => [
                    ['value' => 'nested', 'label' => 'Nested'],
                    ['value' => 'second', 'label' => 'Duplicate'],
                ],
            ],
            ['value' => ['invalid' => new \stdClass()], 'label' => 'Broken group'],
            ['value' => new \stdClass(), 'label' => 'Object value'],
            ['label' => 'No value'],
            'not an option',
        ]);

        $this->assertSame([
            ['value' => '1', 'label' => 'First', 'group' => ''],
            ['value' => 'second', 'label' => 'Second', 'group' => ''],
            ['value' => 'no_label', 'label' => 'no_label', 'group' => ''],
            ['value' => 'nested', 'label' => 'Nested', 'group' => 'Group'],
        ], $combobox->getFlatOptions());
    }

    public function testJsonOptionsCanNotBreakOutOfHtml(): void
    {
        $combobox = $this->createCombobox([
            ['value' => '"\'&', 'label' => '</data><script>alert(1)</script>'],
        ]);

        $json = $combobox->getJsonOptions();

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('>', $json);
        $this->assertStringNotContainsString('&', $json);
        $this->assertStringNotContainsString("'", $json);
        $this->assertSame(
            [['value' => '"\'&', 'label' => '</data><script>alert(1)</script>', 'group' => '']],
            json_decode($json, true)
        );
    }

    public function testJsonOptionsWithInvalidUtf8(): void
    {
        $combobox = $this->createCombobox([['value' => 'a', 'label' => "Invalid \xB1"]]);

        $this->assertNotSame('', $combobox->getJsonOptions());
        $this->assertCount(1, json_decode($combobox->getJsonOptions(), true));
    }

    private function createCombobox(array $options): Combobox
    {
        $optionSource = $this->createStub(OptionSourceInterface::class);
        $optionSource->method('toOptionArray')->willReturn($options);

        $combobox = new Combobox($this->createStub(ObjectManagerInterface::class));
        $combobox->setField(new Field(null, ['options' => $optionSource]));

        return $combobox;
    }
}
