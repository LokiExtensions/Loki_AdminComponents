<?php declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field\FieldType;

class Pagebuilder extends Editor
{
    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/pagebuilder.phtml';
    }
}
