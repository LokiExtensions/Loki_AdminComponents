<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\ExportButton;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Date as DateFilter;
use Magento\Ui\Component\Filters\Type\Input as InputFilter;
use Magento\Ui\Component\Filters\Type\Range as RangeFilter;
use Magento\Ui\Component\Filters\Type\Search as SearchFilter;
use Magento\Ui\Component\Filters\Type\Select as SelectFilter;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\ColumnInterface;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as SelectionsColumn;

/**
 * Reads the definition of a prepared UI component listing: columns, filters, mass actions, buttons and export
 */
class ListingDefinitionReader
{
    public const CELL_TEMPLATE_ACTIONS = 'Loki_AdminComponents::grid/cell/ui_actions.phtml';
    public const CELL_TEMPLATE_SELECT = 'Loki_AdminComponents::grid/cell/ui_select.phtml';
    public const CELL_TEMPLATE_DATE = 'Loki_AdminComponents::grid/cell/ui_date.phtml';
    public const CELL_TEMPLATE_THUMBNAIL = 'Loki_AdminComponents::grid/cell/ui_thumbnail.phtml';
    public const CELL_TEMPLATE_HTML = 'Loki_AdminComponents::grid/cell/html.phtml';
    public const CELL_TEMPLATE_INLINE_EDIT = 'Loki_AdminComponents::grid/cell/ui_inline_edit.phtml';

    /**
     * @param array<string, string> $cellTemplates Cell templates by the end of the JS component path of a column
     */
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly OptionsNormalizer $optionsNormalizer,
        private readonly AuthorizationInterface $authorization,
        private readonly array $cellTemplates = [],
    ) {
    }

    public function read(UiComponentInterface $listing): ListingDefinition
    {
        $columns = [];
        $filters = [];
        $massActions = [];
        $exportOptions = [];
        $editorConfig = [];
        $searchable = false;
        $defaultSorting = null;
        $selectable = false;
        $filterComponents = [];

        $this->walk($listing, function (UiComponentInterface $component) use (
            &$columns,
            &$filterComponents,
            &$massActions,
            &$exportOptions,
            &$editorConfig,
            &$searchable,
            &$defaultSorting,
            &$selectable
        ) {
            $config = (array)$component->getData('config');

            if ($component instanceof Columns) {
                $editorConfig = (array)($config['editorConfig'] ?? []);
                return;
            }

            if ($component instanceof SelectionsColumn) {
                $selectable = true;
                return;
            }

            if ($component instanceof ColumnInterface) {
                $columns[$component->getName()] = $this->readColumn($component, count($columns));
                $sorting = $config['sorting'] ?? null;
                if ($defaultSorting === null && is_string($sorting) && in_array($sorting, ['asc', 'desc'], true)) {
                    $defaultSorting = ['field' => $component->getName(), 'direction' => $sorting];
                }
                return;
            }

            if ($component instanceof SearchFilter) {
                $searchable = true;
                return;
            }

            if ($component instanceof Filters) {
                $filterComponents[] = $component;
                return;
            }

            if ($this->isMassAction($component)) {
                foreach ((array)($config['actions'] ?? []) as $action) {
                    $massAction = $this->readMassAction((array)$action);
                    if ($massAction !== null) {
                        $massActions[] = $massAction;
                    }
                }
                return;
            }

            if ($component instanceof ExportButton) {
                foreach ((array)($config['options'] ?? []) as $option) {
                    $exportOptions[] = [
                        'value' => (string)($option['value'] ?? ''),
                        'label' => (string)($option['label'] ?? ''),
                        'url' => (string)($option['url'] ?? ''),
                    ];
                }
            }
        });

        $columns = $this->rankColumns($columns);

        foreach ($filterComponents as $filterComponent) {
            $filters = array_merge($filters, $this->readFilters($filterComponent, array_keys($columns)));
        }

        $isInlineEditEnabled = !empty($editorConfig['enabled']);
        foreach ($columns as $columnName => $column) {
            if ($isInlineEditEnabled && !empty($column['editor'])
                && in_array($column['cell_template'], ['', self::CELL_TEMPLATE_SELECT, self::CELL_TEMPLATE_DATE], true)) {
                $columns[$columnName]['cell_template'] = self::CELL_TEMPLATE_INLINE_EDIT;
            }

            if ($columns[$columnName]['cell_template'] === '') {
                unset($columns[$columnName]['cell_template']);
            }
        }

        $dataProvider = $listing->getContext()->getDataProvider();
        $dataProviderConfig = (array)$dataProvider->getConfigData();

        return new ListingDefinition(
            (string)$listing->getName(),
            primaryFieldName: (string)$dataProvider->getPrimaryFieldName(),
            aclResource: (string)($dataProviderConfig['aclResource'] ?? ''),
            columns: $columns,
            filters: $filters,
            massActions: $massActions,
            buttons: $this->readButtons($listing),
            exportOptions: $exportOptions,
            editorConfig: $editorConfig,
            searchable: $searchable,
            defaultSorting: $defaultSorting,
            selectable: $selectable,
        );
    }

    /**
     * Positions columns like the core grid: first the columns with a sort order (by sort order), then the other
     * columns in the order of the listing
     */
    private function rankColumns(array $columns): array
    {
        $ranked = array_values($columns);
        usort($ranked, function (array $a, array $b) {
            $aOrder = $a['sort_order'] ?? PHP_INT_MAX;
            $bOrder = $b['sort_order'] ?? PHP_INT_MAX;
            return [$aOrder, $a['position']] <=> [$bOrder, $b['position']];
        });

        foreach ($ranked as $rank => $column) {
            $columns[$column['code']]['position'] = $rank;
            unset($columns[$column['code']]['sort_order']);
        }

        return $columns;
    }

    private function readColumn(UiComponentInterface $column, int $index): array
    {
        $config = (array)$column->getData('config');
        $jsComponent = (string)($config['component'] ?? '');
        $dataType = (string)($config['dataType'] ?? '');
        $options = $this->optionsNormalizer->normalize($config['options'] ?? $column->getData('options'));
        $editor = $config['editor'] ?? false;
        if (is_string($editor) && $editor !== '') {
            $editor = ['editorType' => $editor];
        }

        if (is_array($editor) && empty($editor['editorType'])) {
            $editor['editorType'] = match (true) {
                !empty($options) => 'select',
                $dataType === 'date' => 'date',
                default => 'text',
            };
        }

        $data = [
            'code' => $column->getName(),
            'label' => (string)($config['label'] ?? $column->getName()),
            'visible' => !isset($config['visible']) || (bool)$config['visible'],
            'position' => $index,
            'sort_order' => isset($config['sortOrder']) && is_numeric($config['sortOrder'])
                ? (int)$config['sortOrder'] : null,
            'sortable' => !isset($config['sortable']) || (bool)$config['sortable'],
            'data_type' => $dataType,
            'js_component' => $jsComponent,
            'options' => $options,
            'editor' => is_array($editor) ? $editor : false,
            'date_format' => (string)($config['dateFormat'] ?? ''),
            'timezone' => !isset($config['timezone']) || (bool)$config['timezone'],
            'filter' => is_array($config['filter'] ?? null)
                ? (string)($config['filter']['filterType'] ?? '') : (string)($config['filter'] ?? ''),
            'cell_template' => '',
        ];

        $data['cell_template'] = match (true) {
            $this->getCustomCellTemplate($jsComponent) !== '' => $this->getCustomCellTemplate($jsComponent),
            str_ends_with($jsComponent, 'columns/actions') => self::CELL_TEMPLATE_ACTIONS,
            str_ends_with($jsComponent, 'columns/thumbnail') => self::CELL_TEMPLATE_THUMBNAIL,
            str_ends_with($jsComponent, 'columns/date') || $dataType === 'date' => self::CELL_TEMPLATE_DATE,
            str_ends_with($jsComponent, 'columns/select') || $dataType === 'select' || !empty($options)
                => self::CELL_TEMPLATE_SELECT,
            ($config['bodyTmpl'] ?? '') === 'ui/grid/cells/html' => self::CELL_TEMPLATE_HTML,
            default => '',
        };

        if ($data['cell_template'] === self::CELL_TEMPLATE_ACTIONS) {
            $data['sortable'] = false;
        }

        return $data;
    }

    private function getCustomCellTemplate(string $jsComponent): string
    {
        foreach ($this->cellTemplates as $suffix => $template) {
            if ($jsComponent !== '' && str_ends_with($jsComponent, (string)$suffix)) {
                return $template;
            }
        }

        return '';
    }

    /**
     * Column filters are hidden from Filters::getChildComponents(), so they are loaded by column name
     */
    private function readFilters(Filters $filtersComponent, array $columnNames): array
    {
        $filterComponents = $filtersComponent->getChildComponents();
        foreach ($columnNames as $columnName) {
            $filterComponent = $filtersComponent->getComponent($columnName);
            if ($filterComponent instanceof UiComponentInterface) {
                $filterComponents[$columnName] = $filterComponent;
            }
        }

        $filters = [];
        foreach ($filterComponents as $filterComponent) {
            $filterData = $this->readFilter($filterComponent);
            if ($filterData !== null) {
                $filters[$filterData['code']] = $filterData;
            }
        }

        return $filters;
    }

    private function readFilter(UiComponentInterface $filter): ?array
    {
        $config = (array)$filter->getData('config');
        $code = (string)($config['dataScope'] ?? $filter->getName());
        $label = (string)($config['label'] ?? $code);

        $data = match (true) {
            $filter instanceof SelectFilter => [
                'condition_type' => 'eq',
                'field_type' => 'select',
                'options' => $this->optionsNormalizer->normalize(
                    $config['options'] ?? $filter->getData('options')
                ),
            ],
            $filter instanceof DateFilter => [
                'condition_type' => 'from_to',
                'field_type' => 'from_to',
                'input_type' => !empty($config['options']['showsTime']) ? 'datetime-local' : 'date',
            ],
            $filter instanceof RangeFilter => [
                'condition_type' => 'from_to',
                'field_type' => 'from_to',
                'input_type' => 'number',
            ],
            $filter instanceof InputFilter => [
                'condition_type' => 'like',
                'field_type' => 'input',
            ],
            default => null,
        };

        if ($data === null || $code === '') {
            return null;
        }

        if ($data['field_type'] === 'select' && empty($data['options'])) {
            return null;
        }

        return ['code' => $code, 'label' => $label, ...$data];
    }

    private function readMassAction(array $action): ?array
    {
        if (!empty($action['actionDisable'])) {
            return null;
        }

        $subActionDefinitions = $action['actions'] ?? [];
        if ($subActionDefinitions instanceof \JsonSerializable) {
            $subActionDefinitions = $subActionDefinitions->jsonSerialize();
        }

        $subActions = [];
        foreach ((array)$subActionDefinitions as $subAction) {
            $subAction = $this->readMassAction((array)$subAction);
            if ($subAction !== null) {
                $subActions[] = $subAction;
            }
        }

        $url = (string)($action['url'] ?? '');
        if ($url === '' && empty($subActions)) {
            return null;
        }

        $confirm = $action['confirm'] ?? [];
        return [
            'type' => (string)($action['type'] ?? ''),
            'label' => (string)($action['label'] ?? ''),
            'url' => $url,
            'confirm_title' => is_array($confirm) ? (string)($confirm['title'] ?? '') : '',
            'confirm' => is_array($confirm) ? (string)($confirm['message'] ?? '') : (string)$confirm,
            'actions' => $subActions,
        ];
    }

    private function readButtons(UiComponentInterface $listing): array
    {
        $buttons = [];
        foreach ((array)$listing->getData('buttons') as $buttonName => $button) {
            if (is_string($button) && class_exists($button)) {
                $buttonProvider = $this->objectManager->get($button);
                $button = $buttonProvider instanceof ButtonProviderInterface ? $buttonProvider->getButtonData() : [];
            }

            if (!is_array($button) || empty($button['label'])) {
                continue;
            }

            $aclResource = $button['aclResource'] ?? '';
            if (is_string($aclResource) && $aclResource !== '' && !$this->authorization->isAllowed($aclResource)) {
                continue;
            }

            $buttons[(string)$buttonName] = [
                'name' => (string)$buttonName,
                'label' => (string)$button['label'],
                'url' => (string)($button['url'] ?? ''),
                'class' => (string)($button['class'] ?? ''),
                'on_click' => (string)($button['on_click'] ?? ''),
                'sort_order' => (int)($button['sort_order'] ?? 0),
            ];
        }

        return $buttons;
    }

    /**
     * Some listings use their own mass action class (like product_listing)
     */
    private function isMassAction(UiComponentInterface $component): bool
    {
        return $component instanceof MassAction || $component->getComponentName() === MassAction::NAME;
    }

    private function walk(UiComponentInterface $component, callable $callback): void
    {
        $callback($component);
        if ($component instanceof Filters || $this->isMassAction($component)) {
            return;
        }

        foreach ($component->getChildComponents() as $child) {
            $this->walk($child, $callback);
        }
    }
}
