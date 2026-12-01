<?php declare(strict_types=1);

namespace Loki\AdminComponents\Form\Field\FieldType;

use Stringable;

class Combobox extends Select
{
    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/combobox.phtml';
    }

    /**
     * @return array<int, array{value: string, label: string, group: string}>
     */
    public function getFlatOptions(): array
    {
        $flatOptions = [];
        $this->flattenOptions($this->getOptions(), '', $flatOptions);

        return array_values($flatOptions);
    }

    public function getJsonOptions(): string
    {
        return (string)json_encode(
            $this->getFlatOptions(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    private function flattenOptions(array $options, string $group, array &$flatOptions): void
    {
        foreach ($options as $option) {
            if (!is_array($option) || !array_key_exists('value', $option)) {
                continue;
            }

            $rawLabel = $option['label'] ?? '';
            $label = is_scalar($rawLabel) || $rawLabel instanceof Stringable ? trim((string)$rawLabel, " \t\n\r\0\x0B") : '';

            if (is_array($option['value'])) {
                $this->flattenOptions($option['value'], $label, $flatOptions);
                continue;
            }

            if (!is_scalar($option['value'])) {
                continue;
            }

            $value = (string)$option['value'];
            if ($value === '' || isset($flatOptions[$value])) {
                continue;
            }

            $flatOptions[$value] = [
                'value' => $value,
                'label' => $label !== '' ? $label : $value,
                'group' => $group,
            ];
        }
    }
}
