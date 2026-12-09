<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use Throwable;

/**
 * Grid features that come from a UI component listing: filters, mass actions, export, inline editing and URLs
 */
class UiComponentGridHelper
{
    public function __construct(
        private readonly MuiParamsBuilder $muiParamsBuilder,
        private readonly UiUrlResolver $uiUrlResolver,
        private readonly UiUrlRewriter $uiUrlRewriter,
        private readonly ParamResolver $paramResolver,
    ) {
    }

    public function resolveParams(array $definitions, ?DataObject $row = null): array
    {
        return $this->paramResolver->resolve($definitions, $row);
    }

    public function getDefinition(GridRepository $gridRepository): ?ListingDefinition
    {
        try {
            $providerHandler = $gridRepository->getProviderHandler();
            if (false === $providerHandler instanceof UiComponentHandler) {
                return null;
            }

            return $providerHandler->getDefinition($gridRepository->getProvider());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, array> Filter definitions for FilterFactory::createFromArray()
     */
    public function getGridFilterDefinitions(ListingDefinition $definition): array
    {
        $gridFilters = [];
        foreach ($definition->getFilters() as $code => $filter) {
            $filterDefinition = $filter;
            if (($filter['field_type'] ?? '') === 'select') {
                $filterDefinition['empty_option'] = ' ';
            }

            $gridFilters[$code] = $filterDefinition;
        }

        return $gridFilters;
    }

    /**
     * @return array<string, array> Mass action definitions with an absolute URL
     */
    public function getMassActionDefinitions(ListingDefinition $definition, AbstractBlock $block): array
    {
        $massActions = [];
        foreach ($definition->getMassActions() as $index => $massAction) {
            $massActions[$massAction['type'] !== '' ? $massAction['type'] : (string)$index] =
                $this->prepareMassAction($massAction, $block);
        }

        return $massActions;
    }

    /**
     * @return array<string, string> Hidden form fields for mass actions and export (namespace, search, filters, ...)
     */
    public function getSelectionFields(string $namespace, GridState $gridState, ?ListingDefinition $definition): array
    {
        $params = $this->muiParamsBuilder->buildSelectionParams($gridState, $definition);
        $params['namespace'] = $namespace;

        return $this->muiParamsBuilder->flatten($params);
    }

    public function resolveUrl(string $url, AbstractBlock $block, array $params = []): string
    {
        return $this->uiUrlResolver->resolvePath(
            $url,
            (string)$block->getData('ui_component_route'),
            $this->uiUrlRewriter->getRewrites($this->getUrlRewrites($block)),
            $params
        );
    }

    public function rewriteUrl(string $url, AbstractBlock $block): string
    {
        return $this->uiUrlRewriter->rewriteUrl($url, $this->getUrlRewrites($block));
    }

    /**
     * @return array<string, string|int|float|null> Values of all editable columns of an item, for the core
     * inline editor
     */
    public function getInlineEditData(ListingDefinition $definition, DataObject $item): array
    {
        $data = [];
        foreach ($definition->getEditableColumnNames() as $columnName) {
            $data[$columnName] = $this->toScalar($item->getData($columnName));
        }

        $indexField = $definition->getIndexField();
        $data[$indexField] = $item->getData($indexField);

        return $data;
    }

    /**
     * Select columns of some listings (like the group of a customer) contain a list with one value
     */
    public function toScalar(mixed $value): string|int|float|bool|null
    {
        if (is_array($value) && count($value) === 1) {
            $value = reset($value);
        }

        return is_scalar($value) ? $value : null;
    }

    private function prepareMassAction(array $massAction, AbstractBlock $block): array
    {
        if ($massAction['url'] !== '') {
            $massAction['url'] = $this->rewriteUrl($massAction['url'], $block);
        }

        $massAction['actions'] = array_map(
            fn (array $subAction) => $this->prepareMassAction($subAction, $block),
            $massAction['actions'] ?? []
        );

        return $massAction;
    }

    private function getUrlRewrites(AbstractBlock $block): array
    {
        $rewrites = $block->getData('ui_url_rewrites');
        return is_array($rewrites) ? $rewrites : [];
    }
}
