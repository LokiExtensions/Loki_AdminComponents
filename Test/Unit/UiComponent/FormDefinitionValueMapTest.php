<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\Test\Unit\Traits\ReadValueMap;
use PHPUnit\Framework\TestCase;

final class FormDefinitionValueMapTest extends TestCase
{
    use ReadValueMap;

    public function testBooleanMapsUseTheTextExpectedByCoreSaveControllers(): void
    {
        self::assertSame(
            ['true' => 'true', 'false' => 'false'],
            $this->readValueMap(['true' => true, 'false' => false])
        );
    }

    public function testNumericAndStringMapsKeepTheirExistingValues(): void
    {
        foreach ([
            [['true' => 1, 'false' => 0], ['true' => '1', 'false' => '0']],
            [['true' => 'yes', 'false' => ''], ['true' => 'yes', 'false' => '']],
            [['true' => '01', 'false' => '00'], ['true' => '01', 'false' => '00']],
            [[], ['true' => '1', 'false' => '0']],
            [['true' => false, 'false' => true], ['true' => 'false', 'false' => 'true']],
            [['true' => true], ['true' => 'true', 'false' => '0']],
            [['false' => false], ['true' => '1', 'false' => 'false']],
        ] as [$input, $expected]) {
            self::assertSame($expected, $this->readValueMap($input));
        }
    }

    public function testFieldsWithoutValueMapsRemainUnmapped(): void
    {
        self::assertArrayNotHasKey('value_map', $this->readFieldMetadata(['formElement' => 'checkbox']));
    }

    public function testCheckboxDescriptionIsPreservedAsText(): void
    {
        $field = $this->readFieldMetadata([
            'formElement' => 'checkbox',
            'description' => new \Magento\Framework\Phrase('Merge existing synonyms'),
        ]);

        self::assertSame('Merge existing synonyms', $field['description'] ?? null);
    }
}
