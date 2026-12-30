<?php
declare(strict_types=1);

namespace Loki\AdminComponents\Grid;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\State\FilterState;
use Loki\AdminComponents\Grid\State\FilterStateFactory;
use Magento\Backend\Model\Session;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\NoSuchEntityException;

class State
{
    public function __construct(
        private readonly Session $session,
        private readonly FilterStateFactory $filterStateFactory,
        private readonly BookmarkLoader $bookmarkLoader,
        private readonly string $namespace,
        private readonly int $defaultLimit = 20,
        private readonly int $maximumLimit = 1000,
    ) {
    }

    public function getPage(): int
    {
        $originalPage = (int)$this->get('page');
        $page = $originalPage;

        if ($page < 1) {
            $page = 1;
        }

        if ($page > $this->getTotalPages()) {
            $page = $this->getTotalPages();
        }

        if ($page < 1) {
            $page = 1;
        }

        if ($page !== $originalPage) {
            $this->save('page', $page);
        }

        return $page;
    }

    public function setPage(int $page): void
    {
        $this->save('page', $page);
        $this->saveBookmarkData(['paging' => ['current' => $page]]);
    }

    public function getLimit(): int
    {
        $originalLimit = (int)$this->get('limit');
        $limit = $originalLimit;

        if ($limit < 1) {
            $limit = $this->defaultLimit;
        }

        return min($limit, $this->maximumLimit);
    }

    public function setLimit(int $limit): void
    {
        $limit = min(max($limit, 1), $this->maximumLimit);
        $this->save('limit', $limit);
        $this->saveBookmarkData(['paging' => ['pageSize' => $limit]]);
    }

    public function getSortBy(): string
    {
        $sortBy = (string)$this->get('sort_by');
        if (!preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/D', $sortBy)) {
            return '';
        }

        return $sortBy;
    }

    public function setSortBy(string $sortBy): void
    {
        $this->save('sort_by', $sortBy);
    }

    public function getSortDirection(): string
    {
        $sortDirection = strtoupper((string)$this->get('sort_direction'));
        if (($sortDirection === AbstractDb::SORT_ORDER_ASC)) {
            return AbstractDb::SORT_ORDER_ASC;
        }

        return AbstractDb::SORT_ORDER_DESC;
    }

    public function setSortDirection(string $sortDirection): void
    {
        if ($sortDirection === AbstractDb::SORT_ORDER_ASC) {
            $this->save('sort_direction', $sortDirection);

            return;
        }

        $this->save('sort_direction', AbstractDb::SORT_ORDER_DESC);
    }

    public function getTotalItems(): int
    {
        return (int)$this->get('total_items');
    }

    public function setTotalItems(int $totalItems): void
    {
        $this->save('total_items', $totalItems);
    }

    public function getTotalPages(): int
    {
        return (int)ceil($this->getTotalItems() / $this->getLimit());
    }

    public function getSearch(): string
    {
        return (string)$this->get('search');
    }

    public function setSearch(string $search): void
    {
        $this->save('search', $search);
        $this->saveBookmarkData(['search' => ['value' => $search]]);
    }

    public function getSearchableFields(): array
    {
        return explode(',', (string)$this->get('searchable_fields'));
    }

    /**
     * @param array $searchableFields
     *
     * @return Column[]
     */
    public function setSearchableFields(array $searchableFields): void
    {
        $this->save('searchable_fields', implode(',', $searchableFields));
    }

    /**
     * @return FilterState[]
     * @todo Rename this getFilterStates()
     */
    public function getFilters(): array
    {
        $filters = [];
        $filtersData = json_decode((string)$this->get('filters'), true);
        if (false === is_array($filtersData)) {
            return [];
        }

        foreach ($filtersData as $filterData) {
            if (!isset($filterData['value'])
                || !isset($filterData['field'])
                || !isset($filterData['condition_type'])) {
                continue;
            }

            $value = $filterData['value'];
            if (is_scalar($value)) {
                $value = (string)$value;
            }

            if (false === is_string($value) && false === is_array($value)) {
                continue;
            }

            if (is_string($value) && ($filterData['condition_type'] ?? '') === 'from_to') {
                $range = explode(',', $value, 2);
                $value = ['from' => $range[0], 'to' => $range[1] ?? ''];
            }

            $filters[$filterData['field']] = $this->filterStateFactory->create(
                (string)$filterData['field'],
                $value,
                (string)$filterData['condition_type'],
            );
        }

        return $filters;
    }

    public function getFilterState(string $name): ?FilterState
    {
        $filters = $this->getFilters();
        if (isset($filters[$name])) {
            return $filters[$name];
        }

        return null;
    }

    public function setFilter(string $name, mixed $value, ?string $conditionType = 'like'): void
    {
        $filters = $this->getFilters();

        if (isset($filters[$name])) {
            unset($filters[$name]);
        }

        $filters[$name] = [
            'field' => $name,
            'value' => $value,
            'condition_type' => $conditionType,
        ];

        $this->setFilters($filters);
        $this->saveBookmarkData(['filters' => ['applied' => ['placeholder' => true, $name => $value]]]);
    }

    public function removeFilter(string $name): void
    {
        $filters = $this->getFilters();
        if (!isset($filters[$name])) {
            return;
        }

        unset($filters[$name]);

        $this->setFilters($filters);
        $this->saveBookmarkData(['filters' => ['applied' => [$name => null]]]);
    }

    /**
     * @param mixed[] $filters
     *
     * @return void
     */
    public function setFilters(array $filters): void
    {
        $this->save('filters', json_encode($filters));
    }

    public function getActiveColumns(): array
    {
        try {
            $bookmarkData = $this->getBookmarkData();
        } catch(NoSuchEntityException $e) {
            return [];
        }

        if (false === is_array($bookmarkData['columns'] ?? null)) {
            return [];
        }

        $columns = [];
        foreach ($bookmarkData['columns'] as $columnName => $columnData) {
            if (isset($columnData['visible']) && (int)$columnData['visible'] === 1) {
                $columns[] = $columnName;
            }
        }

        return $columns;
    }

    /**
     * @param string[] $activeColumns
     * @param string[] $allColumns
     */
    public function setActiveColumns(array $activeColumns, array $allColumns = []): void
    {
        try {
            $bookmarkData = $this->getBookmarkData();
        } catch (NoSuchEntityException $e) {
            $bookmarkData = [];
        }

        $bookmarkColumns = isset($bookmarkData['columns']) && is_array($bookmarkData['columns'])
            ? $bookmarkData['columns']
            : [];

        $activeColumns = array_map('strval', $activeColumns);
        $columnNames = array_merge(
            array_map('strval', array_keys($bookmarkColumns)),
            array_map('strval', !empty($allColumns) ? $allColumns : $activeColumns)
        );

        $columnsData = [];
        foreach (array_unique($columnNames) as $columnName) {
            $columnData = $bookmarkColumns[$columnName] ?? [];
            if (!is_array($columnData)) {
                $columnData = [];
            }

            $columnData['visible'] = (int)in_array($columnName, $activeColumns, true);
            $columnsData[$columnName] = $columnData;
        }

        $this->saveBookmarkData(['columns' => $columnsData]);
    }

    /**
     * @return array
     */
    public function toArray(): array
    {
        return [
            'page' => $this->getPage(),
            'limit' => $this->getLimit(),
            'sortBy' => $this->getSortBy(),
            'sortDirection' => $this->getSortDirection(),
            'totalItems' => $this->getTotalItems(),
            'totalPages' => $this->getTotalPages(),
            'searchableFields' => $this->getSearchableFields(),
            'search' => $this->getSearch(),
            'filters' => $this->getFilters(),
            'activeColumns' => $this->getActiveColumns(),
        ];
    }

    public function get(string $name): mixed
    {
        return $this->session->getData($this->namespace.'.'.$name);
    }

    public function save(string $name, mixed $value): void
    {
        $this->session->setData($this->namespace.'.'.$name, $value);
    }

    public function saveBookmarkData(array $bookmarkData): void
    {
        $this->bookmarkLoader->saveBookmarkData($this->namespace, $bookmarkData);
    }

    public function setSorting(string $sortBy, string $sortDirection): void
    {
        $this->setSortBy($sortBy);
        $this->setSortDirection($sortDirection);

        try {
            $bookmarkColumns = $this->getBookmarkData()['columns'] ?? [];
        } catch (NoSuchEntityException) {
            $bookmarkColumns = [];
        }

        $columnsData = [];
        foreach (array_keys(is_array($bookmarkColumns) ? $bookmarkColumns : []) as $columnName) {
            $columnsData[(string)$columnName] = ['sorting' => false];
        }

        if ($sortBy !== '') {
            $columnsData[$sortBy] = ['sorting' => strtolower($this->getSortDirection())];
        }

        if (!empty($columnsData)) {
            $this->saveBookmarkData(['columns' => $columnsData]);
        }
    }

    /**
     * Loads the live state of the bookmark (shared with the core UI grid) into this state
     *
     * @param array<string, string> $filterConditionTypes Filter codes with their condition type
     */
    public function hydrateFromBookmark(array $filterConditionTypes = []): void
    {
        try {
            $bookmarkData = $this->getBookmarkData();
        } catch (NoSuchEntityException) {
            return;
        }

        $search = $bookmarkData['search']['value'] ?? '';
        $this->save('search', is_scalar($search) ? (string)$search : '');

        $this->hydratePaging($bookmarkData['paging'] ?? []);

        $this->save('sort_by', '');
        foreach ((array)($bookmarkData['columns'] ?? []) as $columnName => $columnData) {
            $sorting = is_array($columnData) ? ($columnData['sorting'] ?? false) : false;
            if (is_string($sorting) && in_array(strtoupper($sorting), ['ASC', 'DESC'], true)) {
                $this->setSortBy((string)$columnName);
                $this->setSortDirection(strtoupper($sorting));
                break;
            }
        }

        $appliedFilters = $bookmarkData['filters']['applied'] ?? [];
        if (false === is_array($appliedFilters)) {
            $appliedFilters = [];
        }

        $filters = [];
        foreach ($appliedFilters as $filterName => $filterValue) {
            if (false === isset($filterConditionTypes[$filterName])) {
                continue;
            }

            if ($filterValue === null || $filterValue === '' || $filterValue === []) {
                continue;
            }

            if (is_scalar($filterValue)) {
                $filterValue = (string)$filterValue;
            }

            if (false === is_string($filterValue) && false === is_array($filterValue)) {
                continue;
            }

            $filters[(string)$filterName] = [
                'field' => (string)$filterName,
                'value' => $filterValue,
                'condition_type' => $filterConditionTypes[$filterName],
            ];
        }

        $this->setFilters($filters);
    }

    public function hydratePaging(mixed $paging): void
    {
        if (!is_array($paging)) {
            return;
        }

        if (isset($paging['pageSize']) && is_numeric($paging['pageSize'])) {
            $this->save('limit', min(max((int)$paging['pageSize'], 1), $this->maximumLimit));
        }

        if (isset($paging['current']) && is_numeric($paging['current'])) {
            $this->save('page', max((int)$paging['current'], 1));
        }
    }

    /**
     * Computes missing visibility, sorting and positions without saving them.
     *
     * @param Column[] $columns
     * @param string[] $leadingColumns Columns that come before the data columns (like the core "ids" column)
     * @param array{field: string, direction: string}|null $defaultSorting
     */
    public function getMissingBookmarkDefaults(
        array $columns,
        array $leadingColumns = [],
        ?array $defaultSorting = null
    ): array {
        try {
            $bookmarkData = $this->getBookmarkData();
        } catch (NoSuchEntityException) {
            $bookmarkData = [];
        }

        $bookmarkColumns = is_array($bookmarkData['columns'] ?? null) ? $bookmarkData['columns'] : [];
        $positions = is_array($bookmarkData['positions'] ?? null) ? $bookmarkData['positions'] : [];
        $missingColumns = [];
        $missingPositions = [];
        $nextPosition = empty($positions) ? 0 : max(array_map('intval', $positions)) + 1;
        foreach ($leadingColumns as $leadingColumn) {
            if (false === array_key_exists($leadingColumn, $positions)) {
                $missingPositions[$leadingColumn] = $nextPosition++;
            }
        }

        foreach (array_values($columns) as $column) {
            $code = $column->getCode();
            $columnData = is_array($bookmarkColumns[$code] ?? null) ? $bookmarkColumns[$code] : [];
            if (false === array_key_exists('visible', $columnData)) {
                $missingColumns[$code]['visible'] = $column->isVisible();
            }

            if (false === array_key_exists('sorting', $columnData)) {
                $missingColumns[$code]['sorting'] = $this->getSortingOfColumn($code, $defaultSorting);
            }

            if (false === array_key_exists($code, $positions)) {
                $missingPositions[$code] = $nextPosition++;
            }
        }

        $data = [];
        if (!empty($missingColumns)) {
            $data['columns'] = $missingColumns;
        }

        if (!empty($missingPositions)) {
            $data['positions'] = $missingPositions;
        }

        return $data;
    }

    /**
     * @param Column[] $columns
     * @param string[] $leadingColumns
     * @param array{field: string, direction: string}|null $defaultSorting
     */
    public function completeBookmark(array $columns, array $leadingColumns = [], ?array $defaultSorting = null): void
    {
        $data = $this->getMissingBookmarkDefaults($columns, $leadingColumns, $defaultSorting);
        if ($data !== []) {
            $this->saveBookmarkData($data);
        }
    }

    private function getSortingOfColumn(string $code, ?array $defaultSorting): string|false
    {
        $sortBy = $this->getSortBy();
        if ($sortBy !== '') {
            return $code === $sortBy ? strtolower($this->getSortDirection()) : false;
        }

        if (is_array($defaultSorting) && ($defaultSorting['field'] ?? '') === $code) {
            return strtolower((string)($defaultSorting['direction'] ?? 'asc'));
        }

        return false;
    }

    public function clearFilters(): void
    {
        $this->setFilters([]);
        $this->saveBookmarkData(['filters' => null]);
        $this->saveBookmarkData(['filters' => ['applied' => ['placeholder' => true]]]);
    }

    public function reset(): void
    {
        $this->setFilters([]);
        $this->setSearch('');
    }

    public function resetTransientState(): void
    {
        $this->setFilters([]);
        $this->save('search', '');
    }

    private function getBookmarkData(): array
    {
        return $this->bookmarkLoader->getBookmarkData($this->namespace);
    }
}
