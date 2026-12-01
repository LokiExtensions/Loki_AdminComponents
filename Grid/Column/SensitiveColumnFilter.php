<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Column;

use Magento\Framework\View\Element\AbstractBlock;

class SensitiveColumnFilter
{
    /**
     * @param string[] $patterns
     */
    public function __construct(
        private readonly array $patterns = []
    ) {
    }

    public function isSensitive(string $columnCode, ?AbstractBlock $block = null): bool
    {
        if (in_array($columnCode, $this->getHiddenColumns($block), true)) {
            return true;
        }

        $columnCode = strtolower($columnCode);
        foreach ($this->patterns as $pattern) {
            if (is_string($pattern) && $pattern !== '' && fnmatch(strtolower($pattern), $columnCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string[] $columnCodes
     * @return string[]
     */
    public function filterCodes(array $columnCodes, ?AbstractBlock $block = null): array
    {
        return array_values(array_filter(
            $columnCodes,
            fn ($columnCode) => is_string($columnCode) && false === $this->isSensitive($columnCode, $block)
        ));
    }

    /**
     * @param Column[] $columns
     * @return Column[]
     */
    public function filterColumns(array $columns, ?AbstractBlock $block = null): array
    {
        $explicitColumns = $this->getExplicitColumns($block);

        return array_filter(
            $columns,
            fn (Column $column) => in_array($column->getCode(), $explicitColumns, true)
                || false === $this->isSensitive($column->getCode(), $block)
        );
    }

    /**
     * @return string[]
     */
    private function getHiddenColumns(?AbstractBlock $block): array
    {
        if (false === $block instanceof AbstractBlock) {
            return [];
        }

        return array_values(array_filter(
            array_map('strval', (array)$block->getData('hidden_columns')),
            fn (string $columnCode) => $columnCode !== ''
        ));
    }

    /**
     * @return string[]
     */
    private function getExplicitColumns(?AbstractBlock $block): array
    {
        if (false === $block instanceof AbstractBlock) {
            return [];
        }

        $columnDefinitions = $block->getData('columns');
        if (false === is_array($columnDefinitions)) {
            return [];
        }

        $hiddenColumns = $this->getHiddenColumns($block);

        return array_values(array_filter(
            array_map('strval', array_keys($columnDefinitions)),
            fn (string $columnCode) => false === in_array($columnCode, $hiddenColumns, true)
        ));
    }
}
