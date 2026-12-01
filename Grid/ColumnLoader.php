<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Column\ColumnFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\AbstractBlock;

class ColumnLoader
{
    public function __construct(
        private readonly ColumnFactory $columnFactory,
        private readonly BookmarkLoader $bookmarkLoader,
        private readonly StateManager $stateManager
    ) {
    }

    /**
     * @param AbstractBlock $block
     *
     * @return Column[]
     */
    public function getColumnsFromBlock(AbstractBlock $block): array
    {
        $columnDefinitions = $block->getColumns();
        if (false === is_array($columnDefinitions)) {
            return [];
        }

        $columns = [];
        foreach ($columnDefinitions as $columnCode => $columnDefinition) {
            $columnDefinition['code'] = $columnCode;
            $columns[] = $this->columnFactory->create($columnDefinition);
        }

        return $columns;
    }

    /**
     * @param string $namespace
     *
     * @return Column[]
     */
    public function getColumnsFromNamespace(string $namespace): array
    {
        try {
            $bookmark = $this->bookmarkLoader->getBookmark($namespace);
            $bookmarkIdentifier = $bookmark->getIdentifier();
            $bookmarkData = $bookmark->getConfig();
        } catch (NoSuchEntityException $e) {
            return [];
        }

        $currentBookmark = $bookmarkData['views'][$bookmarkIdentifier] ?? [];

        // @todo: This should not be part of the ColumnLoader at all!
        if (isset($currentBookmark['data']['paging'])) {
            $paging = $currentBookmark['data']['paging'];
            $gridState = $this->stateManager->get($namespace);

            if (isset($paging['pageSize'])) {
                $gridState->setLimit((int)$paging['pageSize']);
            }

            if (isset($paging['current'])) {
                $gridState->setPage((int)$paging['current']);
            }
        }

        if (false === isset($currentBookmark['data']['columns'])) {
            return [];
        }

        $positions = $currentBookmark['data']['positions'] ?? [];

        $columns = [];
        foreach ($currentBookmark['data']['columns'] as $columnName => $columnData) {
            if ($columnName === 'actions') {
                continue;
            }

            $data = ['code' => $columnName];

            if (isset($columnData['visible'])) {
                $data['visible'] = (bool)$columnData['visible'];
            }

            if (isset($positions[$columnName])) {
                $data['position'] = (int)$positions[$columnName];
            }

            $column = $this->columnFactory->create($data);
            if (false === isset($data['visible'])) {
                $column->unsetData('visible');
            }

            $columns[] = $column;
        }

        return $columns;
    }

    public function createColumn(string $columnName): Column
    {
        return $this->columnFactory->create([
            'code' => $columnName,
        ]);
    }

    /**
     * @param Column[] $columns
     *
     * @return Column[]
     */
    public function sortColumns(array $columns): array
    {
        usort($columns, function (Column $a, Column $b) {
            return $this->getSortPosition($a) <=> $this->getSortPosition($b);
        });

        return $columns;
    }

    private function getSortPosition(Column $column): int
    {
        if ($column->getData('position') === null) {
            return PHP_INT_MAX;
        }

        return $column->getPosition();
    }
}
