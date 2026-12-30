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
        $this->assertSame(
            ['field' => 'store_id', 'value' => ['1', '2'], 'condition_type' => 'in'],
            (new FilterState('store_id', ['1', '2'], 'in'))->jsonSerialize()
        );
        $this->assertSame(
            ['field' => 'id', 'value' => ['from' => '0', 'to' => '0'], 'condition_type' => 'from_to'],
            (new FilterState('id', ['from' => '0', 'to' => '0'], 'from_to'))->jsonSerialize()
        );
        $this->assertSame(
            ['field' => 'title', 'value' => 'foo', 'condition_type' => 'like'],
            (new FilterState('title', 'foo', 'like'))->jsonSerialize()
        );
        $this->assertSame('', (new FilterState('title', null, 'like'))->jsonSerialize()['value']);
    }

    public function testJsonEncodingRoundTripsARange(): void
    {
        $encoded = json_encode([new FilterState('id', ['from' => '1', 'to' => ''], 'from_to')]);

        $this->assertSame(['from' => '1', 'to' => ''], json_decode($encoded, true)[0]['value']);
    }
}
