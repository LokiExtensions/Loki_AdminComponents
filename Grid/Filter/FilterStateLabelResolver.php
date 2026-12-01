<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Filter;

use Loki\AdminComponents\Grid\State\FilterState;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;

class FilterStateLabelResolver
{
    private const CONDITION_LABELS = [
        'like' => 'contains',
        'neq' => 'is not',
        'in' => 'is one of',
        'nin' => 'is not one of',
    ];

    private const LIST_CONDITION_TYPES = ['in', 'nin'];

    private const HIDDEN_CONDITION_TYPES = ['', 'eq', 'from_to'];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
    ) {
    }

    public function getLabel(FilterState $filterState, ?FilterInterface $filter = null): string
    {
        if ($filter instanceof FilterInterface && $filter->getLabel() !== '') {
            return (string)__($filter->getLabel());
        }

        return $filterState->getField();
    }

    public function getConditionLabel(FilterState $filterState): string
    {
        $conditionType = $filterState->getConditionType();
        if (in_array($conditionType, self::HIDDEN_CONDITION_TYPES, true)) {
            return '';
        }

        if (isset(self::CONDITION_LABELS[$conditionType])) {
            return (string)__(self::CONDITION_LABELS[$conditionType]);
        }

        return $conditionType;
    }

    public function getValueLabel(FilterState $filterState, ?FilterInterface $filter = null): string
    {
        $value = $filterState->getValue();
        $conditionType = $filterState->getConditionType();

        if ($conditionType === 'from_to') {
            return $this->getRangeLabel($value);
        }

        $optionLabels = $this->getOptionLabels($filter);
        if (empty($optionLabels)) {
            return $filterState->renderValue();
        }

        $values = is_array($value) ? $value : [$value];
        if (is_string($value) && in_array($conditionType, self::LIST_CONDITION_TYPES, true)) {
            $values = explode(',', $value);
        }
        $labels = [];
        foreach ($values as $singleValue) {
            if (!is_scalar($singleValue)) {
                continue;
            }

            $labels[] = $optionLabels[(string)$singleValue] ?? (string)$singleValue;
        }

        return implode(', ', $labels);
    }

    private function getRangeLabel(string|array|null $value): string
    {
        if (is_string($value)) {
            $parts = explode(',', $value, 2);
            $value = ['from' => $parts[0], 'to' => $parts[1] ?? ''];
        }

        if (!is_array($value)) {
            return '';
        }

        $from = is_scalar($value['from'] ?? null) ? trim((string)$value['from'], " \n\r\t\v\0") : '';
        $to = is_scalar($value['to'] ?? null) ? trim((string)$value['to'], " \n\r\t\v\0") : '';

        if ($from !== '' && $to !== '') {
            return $from . ' – ' . $to;
        }

        if ($from !== '') {
            return '≥ ' . $from;
        }

        if ($to !== '') {
            return '≤ ' . $to;
        }

        return '';
    }

    private function getOptionLabels(?FilterInterface $filter): array
    {
        if (!$filter instanceof Filter) {
            return [];
        }

        return $this->flattenOptions($this->getOptions($filter));
    }

    private function getOptions(Filter $filter): array
    {
        $options = $filter->getDataByKey('options');

        if (is_string($options) && $options !== '') {
            $options = $this->objectManager->get($options);
        }

        if ($options instanceof OptionSourceInterface) {
            return $options->toOptionArray();
        }

        if (is_array($options)) {
            return $options;
        }

        return [];
    }

    private function flattenOptions(array $options): array
    {
        $labels = [];
        foreach ($options as $option) {
            if (!is_array($option) || !array_key_exists('value', $option)) {
                continue;
            }

            if (is_array($option['value'])) {
                $labels += $this->flattenOptions($option['value']);
                continue;
            }

            if (!is_scalar($option['value']) || (string)$option['value'] === '') {
                continue;
            }

            $labels[(string)$option['value']] = (string)($option['label'] ?? $option['value']);
        }

        return $labels;
    }
}
