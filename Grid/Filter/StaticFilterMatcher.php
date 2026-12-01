<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Filter;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;

class StaticFilterMatcher
{
    /**
     * @return array<int, array{field: string, value: mixed, condition_type: string}>
     */
    public function getStaticFilters(AbstractBlock $block): array
    {
        $filters = [];
        foreach ((array)$block->getData('static_filters') as $staticFilter) {
            if ($staticFilter instanceof StaticFilterInterface) {
                $filters[] = [
                    'field' => $staticFilter->getCode(),
                    'value' => $staticFilter->getValue(),
                    'condition_type' => $staticFilter->getConditionType(),
                ];
                continue;
            }

            if (false === is_array($staticFilter) || empty($staticFilter['field'])) {
                continue;
            }

            $filters[] = [
                'field' => (string)$staticFilter['field'],
                'value' => $staticFilter['value'] ?? null,
                'condition_type' => (string)($staticFilter['condition_type'] ?? ''),
            ];
        }

        return $filters;
    }

    public function matches(DataObject $item, AbstractBlock $block): bool
    {
        foreach ($this->getStaticFilters($block) as $staticFilter) {
            $itemValue = $item->getData($staticFilter['field']);
            if (false === $this->matchesCondition($itemValue, $staticFilter['value'], $staticFilter['condition_type'])) {
                return false;
            }
        }

        return true;
    }

    private function matchesCondition(mixed $itemValue, mixed $filterValue, string $conditionType): bool
    {
        return match ($conditionType) {
            '', 'eq', 'equals' => $this->equals($itemValue, $filterValue),
            'neq' => false === $this->equals($itemValue, $filterValue),
            'like' => $this->like($itemValue, $filterValue),
            'nlike' => false === $this->like($itemValue, $filterValue),
            'in' => $this->in($itemValue, $filterValue),
            'nin' => false === $this->in($itemValue, $filterValue),
            'gt' => $this->compare($itemValue, $filterValue) > 0,
            'gteq', 'from' => $this->compare($itemValue, $filterValue) >= 0,
            'lt' => $this->compare($itemValue, $filterValue) < 0,
            'lteq', 'to' => $this->compare($itemValue, $filterValue) <= 0,
            'from_to' => $this->fromTo($itemValue, $filterValue),
            'null' => $itemValue === null,
            'notnull' => $itemValue !== null,
            'finset' => in_array((string)$filterValue, explode(',', (string)$itemValue), true),
            default => false,
        };
    }

    private function equals(mixed $itemValue, mixed $filterValue): bool
    {
        if (false === is_scalar($filterValue) && $filterValue !== null) {
            return false;
        }

        return $this->toString($itemValue) === $this->toString($filterValue);
    }

    private function like(mixed $itemValue, mixed $filterValue): bool
    {
        if (false === is_scalar($filterValue)) {
            return false;
        }

        $pattern = preg_quote((string)$filterValue, '/');
        $pattern = str_replace(['%', '_'], ['.*', '.'], $pattern);

        return (bool)preg_match('/^'.$pattern.'$/isu', $this->toString($itemValue));
    }

    private function in(mixed $itemValue, mixed $filterValue): bool
    {
        $values = is_array($filterValue) ? $filterValue : explode(',', (string)$filterValue);
        $values = array_map(fn ($value) => $this->toString($value), $values);

        return in_array($this->toString($itemValue), $values, true);
    }

    private function fromTo(mixed $itemValue, mixed $filterValue): bool
    {
        if (false === is_array($filterValue)) {
            return false;
        }

        $from = $filterValue['from'] ?? null;
        if ($from !== null && $from !== '' && $this->compare($itemValue, $from) < 0) {
            return false;
        }

        $to = $filterValue['to'] ?? null;
        if ($to !== null && $to !== '' && $this->compare($itemValue, $to) > 0) {
            return false;
        }

        return true;
    }

    private function compare(mixed $itemValue, mixed $filterValue): int
    {
        if (is_numeric($itemValue) && is_numeric($filterValue)) {
            return (float)$itemValue <=> (float)$filterValue;
        }

        return strcmp($this->toString($itemValue), $this->toString($filterValue));
    }

    private function toString(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string)$value : '';
    }
}
