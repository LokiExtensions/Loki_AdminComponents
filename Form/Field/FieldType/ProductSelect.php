<?php
declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;

class ProductSelect extends FieldTypeAbstract implements EntitySelectInterface
{
    public function getInputType(): string
    {
        return 'text';
    }

    public function prepareField(Field $field): Field
    {
        $field->setProvider(ProductRepositoryInterface::class);
        $field->setButtonLabel('Select product');
        $field->setNamespace('product_listing');
        if (empty($field->getData('acl_resource'))) {
            $field->setData('acl_resource', 'Magento_Catalog::products');
        }

        if (empty($field->getData('sort_field'))) {
            $field->setData('sort_field', 'entity_id');
            $field->setData('sort_direction', 'DESC');
        }

        if (empty($field->getData('entity_type'))) {
            $field->setData('entity_type', 'product');
        }

        return $field;
    }

    public function getIdField(): string
    {
        return 'entity_id';
    }

    public function getPreviewValue($item): string
    {
        if (false === $item instanceof ProductInterface) {
            return '';
        }

        return $item->getName().' ('.$item->getSku().')';
    }

    public function getPreviewTemplate(): string
    {
        return '%name% (%sku%)';
    }

    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/entity_select.phtml';
    }
}
