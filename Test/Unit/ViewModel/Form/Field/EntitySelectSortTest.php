<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ViewModel\Form\Field;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\ViewModel\Form\Field\EntitySelect;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EntitySelectSortTest extends TestCase
{
    #[DataProvider('getSortFields')]
    public function testSortFieldOnlyAllowsColumnNames(mixed $sortField, string $expected): void
    {
        $this->assertSame($expected, $this->getEntitySelect(['sort_field' => $sortField])->getSortField());
    }

    public static function getSortFields(): array
    {
        return [
            'column' => ['created_at', 'created_at'],
            'missing' => [null, ''],
            'empty' => ['', ''],
            'qualified' => ['main_table.created_at', ''],
            'injection' => ['created_at&sorting[field]=x', ''],
            'space' => ['created_at DESC', ''],
            'newline' => ["created_at\n", ''],
        ];
    }

    #[DataProvider('getSortDirections')]
    public function testSortDirectionIsAscOrDesc(mixed $sortDirection, string $expected): void
    {
        $entitySelect = $this->getEntitySelect(['sort_direction' => $sortDirection]);

        $this->assertSame($expected, $entitySelect->getSortDirection());
    }

    public static function getSortDirections(): array
    {
        return [
            'asc' => ['asc', 'ASC'],
            'ASC' => ['ASC', 'ASC'],
            'desc' => ['desc', 'DESC'],
            'missing' => [null, 'DESC'],
            'invalid' => ['sideways', 'DESC'],
        ];
    }

    private function getEntitySelect(array $fieldData): EntitySelect
    {
        $entitySelect = $this->createPartialMock(EntitySelect::class, ['getField']);
        $entitySelect->method('getField')->willReturn(new Field(null, $fieldData));

        return $entitySelect;
    }
}
