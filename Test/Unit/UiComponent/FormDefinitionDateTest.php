<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\FormDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormDefinitionDateTest extends TestCase
{
    public static function dates(): array
    {
        return [
            ['2030-01-02', '2030-01-02'],
            ['2030-01-02 00:00:00', '2030-01-02'],
            ['1/2/2030', '2030-01-02'],
            ['not a date', 'not a date'],
            [null, null],
        ];
    }

    #[DataProvider('dates')]
    public function testDateValuesAreNormalizedForTheDateInput(?string $stored, ?string $expected): void
    {
        $definition = new FormDefinition('form', 'id', 'id', 'save', fields: [
            'from' => ['path' => 'from', 'form_element' => 'date', 'date_format' => 'M/d/y'],
        ]);

        self::assertSame($expected, $definition->extractValues(['from' => $stored])['from']);
    }
}
