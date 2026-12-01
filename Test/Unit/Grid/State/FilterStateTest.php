<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\State;

use Loki\AdminComponents\Grid\State\FilterState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FilterStateTest extends TestCase
{
    #[DataProvider('values')]
    public function testToStringAlwaysReturnsAString(string|array|null $value, string $expected): void
    {
        $filterState = new FilterState('code', $value, 'eq');

        $this->assertSame($expected, (string)$filterState);
        $this->assertSame($expected, $filterState->renderValue());
    }

    public static function values(): array
    {
        return [
            'string' => ['foo', 'foo'],
            'array' => [['1', '2'], '1,2'],
            'null' => [null, ''],
        ];
    }

    public function testJsonSerializeKeepsTheRawValue(): void
    {
        $filterState = new FilterState('store_id', ['1', '2'], 'in');

        $this->assertSame(
            ['field' => 'store_id', 'value' => '1,2', 'condition_type' => 'in'],
            $filterState->jsonSerialize()
        );
    }
}
