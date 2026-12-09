<?php declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field\FieldType;

/**
 * A select with options that depend on the value of another field (like regions of a country), with an optional
 * text field as custom entry when there are no options (like a region name)
 */
class DependentSelect extends Select
{
    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/dependent_select.phtml';
    }
}
