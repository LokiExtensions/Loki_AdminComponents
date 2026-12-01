<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\CustomerSelect;
use Loki\AdminComponents\Form\Field\FieldType\OrderSelect;
use Loki\AdminComponents\Form\Field\FieldType\ProductSelect;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EntitySelectDefaultSortTest extends TestCase
{
    public static function getFieldTypes(): array
    {
        return [
            'order_select' => [OrderSelect::class, 'created_at'],
            'customer_select' => [CustomerSelect::class, 'entity_id'],
            'product_select' => [ProductSelect::class, 'entity_id'],
        ];
    }

    #[DataProvider('getFieldTypes')]
    public function testDefaultSortIsNewestFirst(string $fieldTypeClass, string $expectedSortField): void
    {
        $field = $this->createFieldType($fieldTypeClass)->prepareField(new Field());

        $this->assertSame($expectedSortField, $field->getData('sort_field'));
        $this->assertSame('DESC', $field->getData('sort_direction'));
    }

    #[DataProvider('getFieldTypes')]
    public function testConfiguredSortIsKept(string $fieldTypeClass): void
    {
        $field = new Field(null, ['sort_field' => 'increment_id', 'sort_direction' => 'ASC']);
        $field = $this->createFieldType($fieldTypeClass)->prepareField($field);

        $this->assertSame('increment_id', $field->getData('sort_field'));
        $this->assertSame('ASC', $field->getData('sort_direction'));
    }

    private function createFieldType(string $fieldTypeClass): object
    {
        if ($fieldTypeClass === OrderSelect::class) {
            return new OrderSelect($this->createStub(OrderRepositoryInterface::class));
        }

        return new $fieldTypeClass();
    }
}
