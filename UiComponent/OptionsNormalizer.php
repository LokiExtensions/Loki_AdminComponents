<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Turns UI component options (an option source, a list of value/label pairs or option groups) into a flat list
 */
class OptionsNormalizer
{
    /**
     * Option properties that the core UI components use for dependent fields (like regions filtered by country)
     */
    private const EXTRA_KEYS = ['country_id', 'is_region_required', 'is_region_visible', 'website_ids'];

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function normalize(mixed $options): array
    {
        if ($options instanceof OptionSourceInterface) {
            $options = $options->toOptionArray();
        }

        if (false === is_array($options)) {
            return [];
        }

        $normalizedOptions = [];
        foreach ($options as $key => $option) {
            if (false === is_array($option)) {
                if (is_scalar($option) || $option instanceof \Stringable) {
                    $normalizedOptions[] = ['value' => (string)$key, 'label' => (string)$option];
                }
                continue;
            }

            $value = $option['value'] ?? null;
            if (is_array($value)) {
                foreach ($this->normalize($value) as $childOption) {
                    $normalizedOptions[] = $childOption;
                }
                continue;
            }

            if ($value === null || (false === is_scalar($value))) {
                continue;
            }

            $label = $option['label'] ?? $value;
            $normalizedOption = [
                'value' => (string)$value,
                'label' => is_scalar($label) || $label instanceof \Stringable ? (string)$label : (string)$value,
            ];

            foreach (self::EXTRA_KEYS as $extraKey) {
                if (isset($option[$extraKey]) && (is_scalar($option[$extraKey]) || is_array($option[$extraKey]))) {
                    $normalizedOption[$extraKey] = $option[$extraKey];
                }
            }

            $normalizedOptions[] = $normalizedOption;
        }

        return $normalizedOptions;
    }

    /**
     * @return array<string, string>
     */
    public function toMap(mixed $options): array
    {
        $map = [];
        foreach ($this->normalize($options) as $option) {
            $map[$option['value']] = $option['label'];
        }

        return $map;
    }
}
