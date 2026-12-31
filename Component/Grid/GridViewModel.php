<?php declare(strict_types=1);

namespace Loki\AdminComponents\Component\Grid;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Column\SensitiveColumnFilter;
use Loki\AdminComponents\Grid\Filter\FilterFactory;
use Loki\AdminComponents\Grid\Filter\FilterStateLabelResolver;
use Loki\AdminComponents\Grid\Filter\StaticFilterInterface;
use Loki\AdminComponents\Grid\MassAction\MassActionFactory;
use Loki\AdminComponents\Grid\State\FilterState;
use Loki\AdminComponents\Provider\ButtonsProviderInterface;
use Loki\AdminComponents\Ui\Button\ButtonInterface;
use Loki\AdminComponents\Ui\Button\ButtonsResolver;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\UrlFactory;
use Magento\Framework\View\Element\AbstractBlock;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Grid\Cell\CellAction;
use Loki\AdminComponents\Grid\Cell\CellActionFactory;
use Loki\AdminComponents\Grid\Cell\CellTemplateResolver;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\UiComponent\EditorValidator;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\UiComponentGridHelper;
use Loki\AdminComponents\Grid\ColumnLoader;
use Loki\AdminComponents\Grid\Filter\FilterInterface;
use Loki\AdminComponents\Grid\MassAction\MassActionInterface;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\StateManager;
use Loki\AdminComponents\Ui\Button\ButtonFactory;
use Loki\Components\Component\ComponentViewModel;
use Loki\Components\Util\CamelCaseConvertor;

/**
 * @method GridRepository getRepository()
 */
class GridViewModel extends ComponentViewModel
{
    private array $items = [];

    private ?array $availableColumns = null;

    private ?array $columns = null;
    private bool $hydrated = false;

    public function __construct(
        protected StateManager $stateManager,
        protected UrlFactory $urlFactory,
        protected CellActionFactory $cellActionFactory,
        protected CamelCaseConvertor $camelCaseConvertor,
        protected CellTemplateResolver $cellTemplateResolver,
        protected ColumnLoader $columnLoader,
        protected ButtonFactory $buttonFactory,
        protected FieldFactory $fieldFactory,
        protected FilterFactory $filterFactory,
        protected MassActionFactory $massActionFactory,
        protected ButtonsResolver $buttonsResolver,
        protected AuthorizationInterface $authorization,
        protected SensitiveColumnFilter $sensitiveColumnFilter,
        protected ?FilterStateLabelResolver $filterStateLabelResolver = null,
        protected ?BookmarkLoader $bookmarkLoader = null,
        protected ?UiComponentGridHelper $uiComponentGridHelper = null,
    ) {
    }

    public function getFilterStateLabelResolver(): FilterStateLabelResolver
    {
        if (!$this->filterStateLabelResolver instanceof FilterStateLabelResolver) {
            $this->filterStateLabelResolver = ObjectManager::getInstance()->get(FilterStateLabelResolver::class);
        }

        return $this->filterStateLabelResolver;
    }

    public function setBlock(AbstractBlock $block): void
    {
        if ($this->block !== $block) {
            $this->resetCache();
        }

        parent::setBlock($block);
    }

    public function getNamespace(): string
    {
        $namespace = (string)$this->getBlock()->getNamespace();
        if (!empty($namespace)) {
            return $namespace;
        }

        $uiComponent = (string)$this->getBlock()->getData('ui_component');
        if (!empty($uiComponent)) {
            return $uiComponent;
        }

        return $this->getBlock()->getNameInLayout();
    }

    public function getAclResource(): string
    {
        return (string)$this->getBlock()->getAclResource();
    }

    public function getCurrentUrl(): string
    {
        return (string)$this->urlFactory->create()->getUrl('*/*/*');
    }

    public function getSearchableFields(): array
    {
        $searchableFields = (array)$this->getBlock()->getSearchableFields();
        if (!empty($searchableFields)) {
            return $searchableFields;
        }

        $uiDefinition = $this->getUiDefinition();
        if ($uiDefinition instanceof ListingDefinition) {
            return $uiDefinition->isSearchable() ? ['fulltext'] : [];
        }

        $searchableFields = $this->getSearchableFieldsFromResourceModel();
        if (empty($searchableFields)) {
            $searchableFields = array_map(
                fn ($column) => (string)$column,
                $this->getRepository()->getProviderHandler()->getColumns($this->getRepository()->getProvider())
            );
        }

        return $this->sensitiveColumnFilter->filterCodes($searchableFields, $this->getBlock());
    }

    /**
     * @return DataObject[]
     */
    public function getItems(): array
    {
        if (!empty($this->items[$this->getNamespace()])) {
            return $this->items[$this->getNamespace()];
        }

        $this->applyStaticFilters();
        $this->items[$this->getNamespace()] = $this->getRepository()->getItems();

        return $this->items[$this->getNamespace()];
    }

    // @todo: Move this to child-class EntitySelectViewModel
    public function hydrateState(): void
    {
        $this->hydrated = true;
        if ($this->getBlock()->getData('hydrate_state') === false) {
            return;
        }

        $filterConditionTypes = [];
        foreach ($this->getGridFilters() as $gridFilter) {
            $filterConditionTypes[$gridFilter->getCode()] = $gridFilter->getConditionType();
        }

        $this->stateManager->get($this->getNamespace())->hydrateFromBookmark($filterConditionTypes);
        $this->items = [];
    }

    private function isAjaxRequest(): bool
    {
        try {
            $request = $this->getContext()->getRequest();
        } catch (\Throwable) {
            return false;
        }

        return is_object($request) && method_exists($request, 'isAjax') && (bool)$request->isAjax();
    }

    public function getCurrentItem(int|string $currentId): ?DataObject
    {
        try {
            return $this->getRepository()->getItem($currentId);
        } catch(\Throwable $e) {
            $this->getContext()->getMessageManager()->addErrorMessage($e->getMessage());
        }

        return null;
    }

    public function applyStaticFilters(): void
    {
        $staticFilters = (array)$this->getBlock()->getStaticFilters();
        if (empty($staticFilters)) {
            return;
        }

        $filters = [];
        foreach ($staticFilters as $staticFilter) {
            if ($staticFilter instanceof StaticFilterInterface) {
                $filters[] = [
                    'field' => $staticFilter->getCode(),
                    'value' => $staticFilter->getValue(),
                    'condition_type' => $staticFilter->getConditionType(),
                ];
                continue;
            }

            $filters[] = [
                'field' => $staticFilter['field'],
                'value' => $staticFilter['value'],
                'condition_type' => $staticFilter['condition_type'],
            ];
        }

        $this->getState()->setFilters($filters);
    }

    public function getValueFromItem(DataObject $item, mixed $propertyName): mixed
    {
        $propertyMethod = 'get'.ucfirst($this->camelCaseConvertor->toCamelCase($propertyName));

        return call_user_func([$item, $propertyMethod]);
    }

    public function getPage(): int
    {
        return $this->getState()->getPage();
    }

    public function getTotalPages(): int
    {
        return $this->getState()->getTotalPages();
    }

    public function getJsComponentName(): ?string
    {
        return 'LokiAdminGridComponent';
    }

    public function getJsData(): array
    {
        $columns = $this->getColumns();
        $stateData = $this->getState()->toArray();

        $stateData['activeColumns'] = $this->getActiveColumns();

        return [
            ...parent::getJsData(),
            ...$stateData,
            'namespace' => $this->getNamespace(),
            'aclResource' => $this->getAclResource(),
            'gridFilters' => $this->getGridFilterStateValues(),
            'columns' => $columns,
            'columnPositions' => $this->getColumnPositions(),
            'newUrl' => $this->getNewUrl(),
            'indexUrl' => $this->getIndexUrl(),
            'currentUrl' => $this->getCurrentUrl(),
            'inlineEditSaveUrl' => $this->getInlineEditSaveUrl(),
        ];
    }

    public function getMissingBookmarkDefaults(): array
    {
        $columns = $this->getColumns();
        $uiDefinition = $this->getUiDefinition();
        $leadingColumns = $uiDefinition instanceof ListingDefinition && $uiDefinition->isSelectable() ? ['ids'] : [];

        return $this->getState()->getMissingBookmarkDefaults(
            $columns,
            $leadingColumns,
            $uiDefinition?->getDefaultSorting()
        );
    }

    /**
     * @return array<string, array{identifier: string, label: string, editable: bool, current: bool}>
     */
    public function getViews(): array
    {
        if (!$this->bookmarkLoader instanceof BookmarkLoader) {
            $this->bookmarkLoader = ObjectManager::getInstance()->get(BookmarkLoader::class);
        }

        return $this->bookmarkLoader->getViews($this->getNamespace());
    }

    public function getActiveViewLabel(): string
    {
        foreach ($this->getViews() as $view) {
            if ($view['current']) {
                return $view['label'];
            }
        }

        return (string)__('Default View');
    }

    public function getColumnPositions(): array
    {
        $columnPositions = [];
        $position = 0;
        foreach ($this->getColumns() as $columnName => $columnLabel) {
            $columnPositions[$columnName] = $position;
            $position++;
        }

        return $columnPositions;
    }

    /**
     * @return Column[]
     */
    public function getAvailableColumns(): array
    {
        if ($this->availableColumns === null) {
            $this->availableColumns = $this->loadAvailableColumns();
        }

        return $this->availableColumns;
    }

    /**
     * @return Column[]
     */
    private function loadAvailableColumns(): array
    {
        $columnsFromNamespace = $this->columnLoader->getColumnsFromNamespace($this->getNamespace());

        return $this->mergeColumnsFromNamespace($this->loadBaseColumns(), $columnsFromNamespace);
    }

    /**
     * @return string[]
     */
    public function getAvailableColumnCodes(): array
    {
        $codes = array_values(array_map(
            fn (Column $column) => $column->getCode(),
            $this->loadBaseColumns()
        ));

        $this->resetCache();

        return $codes;
    }

    /**
     * @return Column[]
     */
    private function loadBaseColumns(): array
    {
        $providerHandler = $this->getRepository()->getProviderHandler();
        $provider = $this->getRepository()->getProvider();
        $columns = $providerHandler->getColumns($provider);

        if (!empty($columns)) {
            return $this->sensitiveColumnFilter->filterColumns($columns, $this->getBlock());
        }

        $items = $this->getItems();
        if (empty($items)) {
            return [];
        }

        $item = array_shift($items);
        if (false === $item instanceof DataObject) {
            return [];
        }

        $columns = [];
        foreach (array_keys($item->getData()) as $columnName) {
            $columns[$columnName] = $this->columnLoader->createColumn((string)$columnName);
        }

        return $this->sensitiveColumnFilter->filterColumns($columns, $this->getBlock());
    }

    private function resetCache(): void
    {
        $this->items = [];
        $this->availableColumns = null;
        $this->columns = null;
    }

    /**
     * @param Column[] $columns
     * @param Column[] $columnsFromNamespace
     *
     * @return Column[]
     */
    private function mergeColumnsFromNamespace(array $columns, array $columnsFromNamespace): array
    {
        foreach ($columns as $column) {
            foreach ($columnsFromNamespace as $columnFromNamespace) {
                if ($column->getCode() === $columnFromNamespace->getCode()) {
                    $column->addData($columnFromNamespace->getData());
                }
            }
        }

        return $columns;
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        if ($this->columns === null) {
            $this->columns = $this->loadColumns();
        }

        return $this->columns;
    }

    /**
     * @return Column[]
     */
    private function loadColumns(): array
    {
        $columns = $this->getAvailableColumns();
        $columnsFromBlock = $this->columnLoader->getColumnsFromBlock($this->block);
        $columnDefinitions = (array)$this->block->getColumns();

        if (!empty($columnsFromBlock)) {
            foreach ($columnsFromBlock as $columnFromBlock) {
                $columnData = $columnFromBlock->getData();

                // Only an explicit visibility in the layout overrides the visibility from the bookmark
                if (false === isset($columnDefinitions[$columnFromBlock->getCode()]['visible'])) {
                    unset($columnData['visible']);
                }

                foreach ($columns as $column) {
                    if ($column->getCode() !== $columnFromBlock->getCode()) {
                        continue;
                    }

                    $column->setData(array_merge($column->getData(), $columnData));
                }
            }
        }

        return $this->columnLoader->sortColumns($columns);
    }

    public function getVisibleColumns(): array
    {
        return array_filter($this->getColumns(), function(Column $column) {
            return $column->isVisible();
        });
    }

    /**
     * @return string[]
     */
    public function getActiveColumns(): array
    {
        return array_values(array_map(
            fn (Column $column) => $column->getCode(),
            $this->getVisibleColumns()
        ));
    }

    public function getIndexUrl(): string
    {
        $indexUrl = $this->getBlock()->getData('index_url');
        if (empty($indexUrl)) {
            $indexUrl = '*/*/index';
        }

        return $this->urlFactory->create()->getUrl($indexUrl);
    }

    public function getNewUrl(): string
    {
        $newUrl = $this->getBlock()->getData('new_url');
        if (empty($newUrl)) {
            $newUrl = '*/*/form';
        }

        return $this->urlFactory->create()->getUrl($newUrl);
    }

    public function getEditUrl(array $params = []): string
    {
        $editUrl = $this->getBlock()->getData('edit_url');
        if (empty($editUrl)) {
            $editUrl = '*/*/form';
        }

        return $this->urlFactory->create()->getUrl($editUrl, $params);
    }

    public function getCellTemplate(DataObject $dataObject, Column $column): string
    {
        if ($column->getCellTemplate()) {
            return $column->getCellTemplate();
        }

        $propertyName = $column->getCode();
        $cellTemplates = $this->getCellTemplates();
        if (!empty($cellTemplates) && array_key_exists($propertyName, $cellTemplates)) {
            return (string)$cellTemplates[$propertyName];
        }

        if ((string)$this->getBlock()->getData('ui_component') !== '') {
            // Rows of a UI component are already prepared by its columns (like a formatted price)
            return 'Loki_AdminComponents::grid/cell/default.phtml';
        }

        return $this->cellTemplateResolver->resolve($dataObject, $propertyName, $this->getNamespace());
    }

    public function getCellTemplates(): array
    {
        return (array)$this->getBlock()->getCellTemplates();
    }

    /**
     * @return ButtonInterface[]
     */
    public function getButtons(): array
    {
        return $this->buttonsResolver->resolve($this->getRepository());
    }

    /**
     * @return MassActionInterface[]
     */
    public function getMassActions(): array
    {
        $massActions = [];
        $massActionDefinitions = (array)$this->getBlock()->getMassActions();
        $uiDefinition = $this->getUiDefinition();
        if (empty($massActionDefinitions) && $uiDefinition instanceof ListingDefinition) {
            $massActionDefinitions = $this->getUiComponentGridHelper()->getMassActionDefinitions(
                $uiDefinition,
                $this->getBlock()
            );
        }

        foreach ($massActionDefinitions as $massActionId => $massAction) {
            if ($massAction instanceof MassActionInterface) {
                $aclResource = method_exists($massAction, 'getAclResource') ? $massAction->getAclResource() : '';
                if (false === $this->isActionAllowed(['acl_resource' => $aclResource])) {
                    continue;
                }

                $massActions[$massActionId] = $massAction;
                continue;
            }

            if (is_array($massAction)) {
                if (false === $this->isActionAllowed($massAction)) {
                    continue;
                }

                $massActions[$massActionId] = $this->massActionFactory->create(
                    $massAction['label'],
                    $massAction['url'],
                    isset($massAction['url_parameters']) ? $massAction['url_parameters'] : [],
                    $massAction,
                );
            }
        }

        return $massActions;
    }

    /**
     * @deprecated Use getEditAction() instead
     */
    public function getRowAction(DataObject $item): CellAction
    {
        return $this->getEditAction($item);
    }

    public function getEditAction(DataObject $item): CellAction
    {
        // @todo: Retrieve ID from primary key
        $editUrl = $this->getEditUrl(['id' => $item->getId()]);

        return $this->cellActionFactory->create($this->getEditLabel(), $editUrl);
    }

    private function getEditLabel(): string
    {
        $editLabel = $this->getBlock()->getEditLabel();
        if (!empty($editLabel)) {
            return $editLabel;
        }

        return 'Edit';
    }

    /**
     * @return FilterInterface[]
     */
    public function getGridFilters(): array
    {
        $gridFilters = [];
        $gridFilterDefinitions = (array)$this->getBlock()->getGridFilters();
        $uiDefinition = $this->getUiDefinition();
        if (empty($gridFilterDefinitions) && $uiDefinition instanceof ListingDefinition) {
            $gridFilterDefinitions = $this->getUiComponentGridHelper()->getGridFilterDefinitions($uiDefinition);
        }

        if (empty($gridFilterDefinitions)) {
            return [];
        }

        foreach ($gridFilterDefinitions as $gridFilterDefinitionCode => $gridFilterDefinition) {
            if ($gridFilterDefinition instanceof FilterInterface) {
                $gridFilters[$gridFilterDefinition->getCode()] = $gridFilterDefinition;
                continue;
            }

            if (!isset($gridFilterDefinition['code'])) {
                $gridFilterDefinition['code'] = $gridFilterDefinitionCode;
            }

            $gridFilters[$gridFilterDefinition['code']] = $this->filterFactory->createFromArray($gridFilterDefinition);
        }

        return $gridFilters;
    }

    /**
     * @return FilterState[]
     */
    public function getGridFilterStates(): array
    {
        $gridFilterStates = [];
        foreach ($this->getGridFilters() as $gridFilter) {
            $filterState = $this->getState()->getFilterState($gridFilter->getCode());
            if (empty($filterState)) {
                continue;
            }

            $gridFilterStates[$gridFilter->getCode()] = $filterState;
        }

        return $gridFilterStates;
    }

    private function getGridFilterStateValues(): array
    {
        $values = [];
        foreach ($this->getGridFilters() as $gridFilter) {
            $gridFilterState = $this->getState()->getFilterState($gridFilter->getCode());
            $value = $gridFilterState instanceof FilterState
                ? $gridFilterState->getValue()
                : $gridFilter->getDefaultValue();
            $values[$gridFilter->getCode()] = $value;
        }

        return $values;
    }

    /**
     * @param DataObject $item
     *
     * @return CellAction[]
     */
    public function getCellActions(DataObject $item): array
    {
        if (false === $this->allowActions()) {
            return [];
        }

        $cellActions = [];

        if (false === $this->skipEditAction()) {
            $cellActions[] = $this->getEditAction($item);
        }

        $cellActions = array_merge($cellActions, $this->getAdditionalActions($item));

        return $cellActions;
    }

    private function skipEditAction(): bool
    {
        if ($this->getBlock()->hasData('skip_edit_action')) {
            return (bool)$this->getBlock()->getSkipEditAction();
        }

        return $this->getUiDefinition() instanceof ListingDefinition;
    }

    public function showActionsColumn(): bool
    {
        if (false === $this->allowActions()) {
            return false;
        }

        return false === $this->skipEditAction() || !empty((array)$this->getBlock()->getRowActions());
    }

    public function showSelectColumn(): bool
    {
        if ($this->getBlock()->hasData('show_select_column')) {
            return (bool)$this->getBlock()->getData('show_select_column');
        }

        $uiDefinition = $this->getUiDefinition();
        if ($uiDefinition instanceof ListingDefinition) {
            return $uiDefinition->isSelectable();
        }

        return true;
    }

    public function getUiDefinition(): ?ListingDefinition
    {
        if ((string)$this->getBlock()->getData('ui_component') === '') {
            return null;
        }

        return $this->getUiComponentGridHelper()->getDefinition($this->getRepository());
    }

    public function getUiComponentGridHelper(): UiComponentGridHelper
    {
        if (!$this->uiComponentGridHelper instanceof UiComponentGridHelper) {
            $this->uiComponentGridHelper = ObjectManager::getInstance()->get(UiComponentGridHelper::class);
        }

        return $this->uiComponentGridHelper;
    }

    /**
     * @return array<string, string> Hidden fields that tell the core controllers (mass actions, export) which
     * items are selected via the filters and search of this grid
     */
    public function getMuiSelectionFields(): array
    {
        return $this->getUiComponentGridHelper()->getSelectionFields(
            $this->getNamespace(),
            $this->getState(),
            $this->getUiDefinition()
        );
    }

    /**
     * @return array<int, array{value: string, label: string, url: string}>
     */
    public function getExportOptions(): array
    {
        $exportOptions = $this->getBlock()->getData('export_options');
        if (is_array($exportOptions)) {
            return $exportOptions;
        }

        return $this->getUiDefinition()?->getExportOptions() ?? [];
    }

    public function getInlineEditSaveUrl(): string
    {
        return $this->getUiDefinition()?->getInlineEditSaveUrl() ?? '';
    }

    /**
     * @return array{namespace: string, rules: array<string, true>, messages: array<string, string>} Validation rules
     * of the inline editor of a column of a UI component listing, to apply in the browser and on the server
     */
    public function getInlineEditValidation(Column $column): array
    {
        $uiDefinition = $this->getUiDefinition();
        if (false === $uiDefinition instanceof ListingDefinition) {
            return ['namespace' => '', 'rules' => [], 'messages' => []];
        }

        $editorValidator = ObjectManager::getInstance()->get(EditorValidator::class);

        return [
            'namespace' => $uiDefinition->getNamespace(),
            'rules' => $editorValidator->getRules($column->getData('editor')),
            'messages' => $editorValidator->getMessages(),
        ];
    }

    public function getInlineEditData(DataObject $item): array
    {
        $uiDefinition = $this->getUiDefinition();
        if (false === $uiDefinition instanceof ListingDefinition) {
            return [];
        }

        return $this->getUiComponentGridHelper()->getInlineEditData($uiDefinition, $item);
    }

    /**
     * Row actions of a UI component actions column, with overrides from the block argument "ui_row_actions" (for
     * actions that open a modal in the core grid, like editing a customer address)
     *
     * @return array<string, array>
     */
    public function getUiRowActions(DataObject $item, string $columnName): array
    {
        $actions = $item->getData($columnName);
        $actions = is_array($actions) ? $actions : [];
        foreach ((array)$this->getBlock()->getData('ui_row_actions') as $actionName => $override) {
            if (false === is_array($override) || empty($override['url'])) {
                continue;
            }

            $params = $this->getUiComponentGridHelper()->resolveParams((array)($override['params'] ?? []), $item);
            $action = is_array($actions[$actionName] ?? null) ? $actions[$actionName] : [];
            unset($action['callback']);
            $action['href'] = $this->urlFactory->create()->getUrl((string)$override['url'], $params);
            if (!empty($override['label'])) {
                $action['label'] = (string)__($override['label']);
            }

            $actions[(string)$actionName] = $action;
        }

        return $actions;
    }

    public function getUiButtonUrl(string $route, array $params = []): string
    {
        return $this->urlFactory->create()->getUrl(
            $route,
            $this->getUiComponentGridHelper()->resolveParams($params)
        );
    }

    public function rewriteUiUrl(string $url): string
    {
        return $this->getUiComponentGridHelper()->rewriteUrl($url, $this->getBlock());
    }

    public function isColumnSortable(Column $column): bool
    {
        return $column->getData('sortable') !== false;
    }

    public function allowActions(): bool
    {
        if ((bool)$this->getBlock()->getData('hide_actions') === true) {
            return false;
        }

        return true;
    }

    public function getState(): State
    {
        if (false === $this->hydrated && false === $this->isAjaxRequest()) {
            $this->hydrateState();
        }

        return $this->stateManager->get($this->getNamespace());
    }

    /**
     * @param DataObject $item
     * @return CellAction[]
     */
    protected function getAdditionalActions(DataObject $item): array
    {
        $actions = [];
        $actionsFromBlock = (array)$this->getBlock()->getRowActions();
        if (!empty($actionsFromBlock)) {
            foreach ($actionsFromBlock as $action) {
                if (false === $this->isActionAllowed((array)$action)) {
                    continue;
                }

                $actions[] = $this->cellActionFactory->createFromData([
                    'id' => $item->getId(),
                    ...$action,
                ]);
            }
        }

        return $actions;
    }

    private function isActionAllowed(array $action): bool
    {
        $aclResource = $action['acl_resource'] ?? '';
        if (!is_string($aclResource) || $aclResource === '') {
            return true;
        }

        return $this->authorization->isAllowed($aclResource);
    }

    private function getSearchableFieldsFromResourceModel(): array
    {
        $resourceModel = $this->getResourceModel();
        if (!$resourceModel) {
            return [];
        }

        $searchableFields = [];
        $tableColumns = $resourceModel->getConnection()->describeTable($resourceModel->getMainTable());
        foreach ($tableColumns as $tableColumn) {
            if (in_array($tableColumn['DATA_TYPE'], ['varchar', 'text', 'smalltext', 'mediumtext'])) {
                $searchableFields[] = $tableColumn['COLUMN_NAME'];
            }
        }

        return $searchableFields;
    }

    private function getResourceModel(): ?AbstractDb
    {
        return $this->getRepository()->getResourceModel();
    }
}
