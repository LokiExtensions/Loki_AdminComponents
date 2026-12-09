<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Loki\AdminComponents\Grid\State as GridState;

/**
 * Builds the request parameters that the core UI grid sends to mui/index/render, mui/export/* and mass action
 * controllers (search, filters, sorting, paging) from the state of a Loki grid
 */
class MuiParamsBuilder
{
    public function build(GridState $gridState, ?ListingDefinition $definition = null): array
    {
        $params = [
            'search' => $gridState->getSearch(),
            'filters' => $this->buildFilters($gridState),
            'paging' => [
                'pageSize' => $gridState->getLimit(),
                'current' => $gridState->getPage(),
            ],
            'isAjax' => 'true',
        ];

        $sorting = $this->buildSorting($gridState, $definition);
        if ($sorting !== null) {
            $params['sorting'] = $sorting;
        }

        return $params;
    }

    /**
     * Parameters for controllers that act on the whole filtered selection (mass actions and export)
     */
    public function buildSelectionParams(GridState $gridState, ?ListingDefinition $definition = null): array
    {
        $params = $this->build($gridState, $definition);
        unset($params['paging'], $params['isAjax']);

        return $params;
    }

    /**
     * Flattens nested parameters into HTML form field names (filters[title] => value)
     *
     * @return array<string, string>
     */
    public function flatten(array $params, string $prefix = ''): array
    {
        $fields = [];
        foreach ($params as $key => $value) {
            $name = $prefix === '' ? (string)$key : $prefix.'['.$key.']';
            if (is_array($value)) {
                $fields = array_merge($fields, $this->flatten($value, $name));
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            if (is_scalar($value)) {
                $fields[$name] = (string)$value;
            }
        }

        return $fields;
    }

    private function buildFilters(GridState $gridState): array
    {
        $filters = ['placeholder' => 'true'];
        foreach ($gridState->getFilters() as $filterState) {
            $value = $filterState->getValue();
            if (is_array($value)) {
                $value = array_filter(
                    $value,
                    fn ($subValue) => $subValue !== null && $subValue !== ''
                );
                if ($value === []) {
                    continue;
                }
            }

            if ($value === null || $value === '') {
                continue;
            }

            $filters[$filterState->getField()] = $value;
        }

        return $filters;
    }

    private function buildSorting(GridState $gridState, ?ListingDefinition $definition): ?array
    {
        $sortBy = $gridState->getSortBy();
        if ($sortBy !== '') {
            return [
                'field' => $sortBy,
                'direction' => strtolower($gridState->getSortDirection()),
            ];
        }

        return $definition?->getDefaultSorting();
    }
}
