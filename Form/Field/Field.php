<?php
declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field;

use Loki\AdminComponents\Form\Field\FieldType\Editor;
use Loki\AdminComponents\Form\Field\FieldType\Input;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use RuntimeException;

class Field extends DataObject
{
    public function __construct(
        private ?AbstractBlock $block = null,
        array $data = [],
    ) {
        parent::__construct($data);
    }

    public function getLabel(): string
    {
        return (string)$this->getData('label');
    }

    public function getDomId(): string
    {
        $domId = strtolower($this->getScope().'-'.$this->getCode());

        return preg_replace('/([^a-z0-9\-]+)/', '-', $domId);
    }

    public function getCode(): string
    {
        return (string)$this->getData('code');
    }

    public function isRequired(): bool
    {
        return (bool)$this->getData('required');
    }

    /** @return array{propertyName: string, propertyValue: string}|null */
    public function getVisibilityCondition(): ?array
    {
        $depends = $this->getData('depends');
        if (!is_array($depends) || !is_string($depends['propertyName'] ?? null) || $depends['propertyName'] === ''
            || !is_scalar($depends['propertyValue'] ?? null)) {
            return null;
        }

        return [
            'propertyName' => $depends['propertyName'],
            'propertyValue' => $this->normalizeConditionValue($depends['propertyValue']),
        ];
    }

    public function isApplicable(DataObject $item): bool
    {
        $condition = $this->getVisibilityCondition();
        if ($condition === null) {
            return true;
        }

        $value = $item->getDataByKey($condition['propertyName']);
        return is_scalar($value) && $this->normalizeConditionValue($value) === $condition['propertyValue'];
    }

    private function normalizeConditionValue(bool|float|int|string $value): string
    {
        return (string)(is_bool($value) ? (int)$value : $value);
    }

    public function allowHtml(): bool
    {
        if ($this->getFieldType() instanceof Editor) {
            return true;
        }

        return (bool)$this->getData('allow_html');
    }

    public function getScope(): string
    {
        return (string)$this->getData('scope');
    }

    public function getAlpineSetter(): string
    {
        $alpineSetter = (string)$this->getData('alpine_setter');
        if ($alpineSetter) {
            return $alpineSetter;
        }

        return 'setValue';
    }

    public function getFieldType(): FieldTypeInterface
    {
        $fieldType = $this->getData('field_type');

        if (false === $fieldType instanceof FieldTypeInterface) {
            throw new RuntimeException('Field type must be an instance of '.FieldTypeInterface::class);
        }

        $fieldType = $fieldType->setField($this);
        if (method_exists($fieldType, 'prepareField')) {
            $fieldType->prepareField($this);
        }

        return $fieldType;
    }

    public function setBlock(AbstractBlock $block): self
    {
        $this->block = $block;

        return $this;
    }

    public function getBlock(): ?AbstractBlock
    {
        return $this->block;
    }

    public function getFieldAttributes(): array
    {
        $fieldAttributes = (array)$this->getData('field_attributes');

        if ($this->isRequired()) {
            $fieldAttributes['required'] = null;
        }

        if ($this->isHidden() && $this->getFieldType() instanceof Input) {
            $fieldAttributes['type'] = 'hidden';
        }

        return array_filter(
            $fieldAttributes,
            fn ($attributeName) => is_string($attributeName)
                && preg_match('/^[a-zA-Z_:@][a-zA-Z0-9_:@.\-]*$/D', $attributeName),
            ARRAY_FILTER_USE_KEY
        );
    }

    public function getLabelAttributes(): array
    {
        return (array)$this->getData('label_attributes');
    }


    public function getSortOrder(): int
    {
        return (int)$this->getData('sort_order');
    }

    public function isVisible(): bool
    {
        $visible = $this->getData('visible');
        if (is_bool($visible)) {
            return $visible;
        }

        return true;
    }

    public function isHidden(): bool
    {
        $hidden = $this->getData('hidden');
        if (is_bool($hidden)) {
            return $hidden;
        }

        return false;
    }

    // @todo: Move this to EntitySelectField
    public function setProvider(string|object $className)
    {
        $this->setData('provider', $className);
    }

    // @todo: Move this to EntitySelectField
    public function getProvider(): string|object
    {
        return $this->getData('provider');
    }

    // @todo: Move this to EntitySelectField
    public function setButtonLabel(string $buttonLabel)
    {
        $this->setData('button_label', $buttonLabel);
    }

    // @todo: Move this to EntitySelectField
    public function getButtonLabel(): string
    {
        return $this->getData('button_label');
    }

    // @todo: Move this to EntitySelectField
    public function setNamespace(string $namespace)
    {
        $this->setData('namespace', $namespace);
    }

    // @todo: Move this to EntitySelectField
    public function getNamespace(): string
    {
        return $this->getData('namespace');
    }
}
