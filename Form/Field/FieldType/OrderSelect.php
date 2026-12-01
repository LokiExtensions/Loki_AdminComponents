<?php
declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

class OrderSelect extends FieldTypeAbstract implements EntitySelectInterface
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
    ) {
    }

    public function getInputType(): string
    {
        return 'text';
    }

    public function prepareField(Field $field): Field
    {
        $field->setProvider($this->orderRepository);
        $field->setButtonLabel('Select order');
        $field->setNamespace('sales_order_grid');
        if (empty($field->getData('acl_resource'))) {
            $field->setData('acl_resource', 'Magento_Sales::sales_order');
        }

        if (empty($field->getData('sort_field'))) {
            $field->setData('sort_field', 'created_at');
            $field->setData('sort_direction', 'DESC');
        }

        if (empty($field->getData('entity_type'))) {
            $field->setData('entity_type', 'order');
        }

        return $field;
    }

    public function getIdField(): string
    {
        return 'entity_id';
    }

    public function getPreviewValue($item): string
    {
        if (false === $item instanceof OrderInterface) {
            return '';
        }

        return '#'.$item->getIncrementId();
    }

    public function getPreviewTemplate(): string
    {
        return '#%increment_id%';
    }

    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/entity_select.phtml';
    }
}
