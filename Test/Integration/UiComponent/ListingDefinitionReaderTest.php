<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Loki\AdminComponents\UiComponent\ListingDefinitionReader;
use Loki\AdminComponents\UiComponent\ListingLoader;
use Magento\Framework\Authorization;
use Magento\Framework\AuthorizationInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * An admin is logged in, because UI components disable inline editing for admins without permission
 *
 * @magentoAppArea adminhtml
 */
class ListingDefinitionReaderTest extends AbstractBackendController
{
    public function testCmsPageListingIsReadFromTheUiComponentXml(): void
    {
        $definition = Bootstrap::getObjectManager()->create(ListingDefinitionProvider::class)->get('cms_page_listing');

        $this->assertSame('cms_page_listing', $definition->getNamespace());
        $this->assertSame('page_id', $definition->getPrimaryFieldName());
        $this->assertSame('Magento_Cms::page', $definition->getAclResource());
        $this->assertTrue($definition->isSearchable());
        $this->assertSame(['field' => 'page_id', 'direction' => 'asc'], $definition->getDefaultSorting());

        $columns = $definition->getColumns();
        $this->assertArrayNotHasKey('ids', $columns);
        foreach (['page_id', 'title', 'identifier', 'page_layout', 'store_id', 'is_active', 'creation_time', 'actions'] as $name) {
            $this->assertArrayHasKey($name, $columns);
        }

        $this->assertSame('Title', $columns['title']['label']);
        $this->assertTrue($columns['title']['visible']);
        $this->assertFalse($columns['meta_title']['visible']);
        $this->assertFalse($columns['store_id']['sortable']);
        $this->assertFalse($columns['actions']['sortable']);
        $this->assertSame(ListingDefinitionReader::CELL_TEMPLATE_ACTIONS, $columns['actions']['cell_template']);
        $this->assertSame(ListingDefinitionReader::CELL_TEMPLATE_INLINE_EDIT, $columns['title']['cell_template']);
        $this->assertSame(ListingDefinitionReader::CELL_TEMPLATE_INLINE_EDIT, $columns['is_active']['cell_template']);
        $this->assertSame(ListingDefinitionReader::CELL_TEMPLATE_DATE, $columns['creation_time']['cell_template']);
        $this->assertSame(ListingDefinitionReader::CELL_TEMPLATE_HTML, $columns['store_id']['cell_template']);
        $this->assertContains(['value' => '1', 'label' => 'Enabled'], $columns['is_active']['options']);

        $filters = $definition->getFilters();
        $this->assertSame('like', $filters['title']['condition_type']);
        $this->assertSame('from_to', $filters['page_id']['condition_type']);
        $this->assertSame('number', $filters['page_id']['input_type']);
        $this->assertSame('from_to', $filters['creation_time']['condition_type']);
        $this->assertSame('eq', $filters['is_active']['condition_type']);
        $this->assertSame('select', $filters['store_id']['field_type']);
        $this->assertArrayNotHasKey('asset_id', $filters);

        $massActions = array_column($definition->getMassActions(), null, 'type');
        $this->assertSame(['delete', 'disable', 'enable'], array_keys($massActions));
        $this->assertStringContainsString('cms/page/massDelete', $massActions['delete']['url']);
        $this->assertSame('Are you sure you want to delete selected items?', $massActions['delete']['confirm']);

        $this->assertTrue($definition->isInlineEditEnabled());
        $this->assertStringContainsString('cms/page/inlineEdit', $definition->getInlineEditSaveUrl());
        $this->assertSame(['title', 'identifier', 'page_layout', 'is_active'], array_slice($definition->getEditableColumnNames(), 0, 4));
        $this->assertSame('select', $columns['page_layout']['editor']['editorType']);

        $this->assertArrayHasKey('add', $definition->getButtons());
        $this->assertSame('Add New Page', $definition->getButtons()['add']['label']);
    }

    public function testInlineEditingIsDisabledWithoutPermission(): void
    {
        $om = Bootstrap::getObjectManager();
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(fn ($resource) => $resource !== 'Magento_Cms::save');
        $om->addSharedInstance($authorization, Authorization::class);

        try {
            $definition = $om->create(ListingDefinitionProvider::class, [
                'listingLoader' => $om->create(ListingLoader::class),
            ])->get('cms_page_listing');
        } finally {
            $om->removeSharedInstance(Authorization::class);
        }

        $this->assertFalse($definition->isInlineEditEnabled());
        $this->assertArrayNotHasKey('cell_template', $definition->getColumns()['title']);
    }

    public function testListingsWithoutSelectionsOrKeywordSearchAreDetected(): void
    {
        $provider = Bootstrap::getObjectManager()->create(ListingDefinitionProvider::class);

        $customerGroups = $provider->get('customer_group_listing', 'customer/group');
        $this->assertFalse($customerGroups->isSelectable());
        $this->assertFalse($customerGroups->isSearchable());
        $this->assertSame([], $customerGroups->getMassActions());

        $cmsPages = $provider->get('cms_page_listing', 'cms/page');
        $this->assertTrue($cmsPages->isSelectable());
        $this->assertTrue($cmsPages->isSearchable());
    }

    public function testColumnsWithoutSortOrderComeAfterColumnsWithSortOrder(): void
    {
        $columns = Bootstrap::getObjectManager()->create(ListingDefinitionProvider::class)
            ->get('search_synonyms_grid', 'search/synonyms')
            ->getColumns();

        $positions = array_map(fn (array $column) => $column['position'], $columns);
        asort($positions);
        $this->assertSame(['group_id', 'synonyms', 'website_id', 'store_id', 'actions'], array_keys($positions));
    }

    public function testSalesOrderGridHasExportOptions(): void
    {
        $definition = Bootstrap::getObjectManager()->create(ListingDefinitionProvider::class)->get('sales_order_grid');

        $exportOptions = array_column($definition->getExportOptions(), null, 'value');
        $this->assertArrayHasKey('csv', $exportOptions);
        $this->assertArrayHasKey('xml', $exportOptions);
        $this->assertStringContainsString('mui/export/gridToCsv', $exportOptions['csv']['url']);
        $this->assertSame('main_table.entity_id', $definition->getPrimaryFieldName());
        $this->assertSame('entity_id', $definition->getIndexField());
    }

    public function testMassActionsOfAListingWithItsOwnMassActionClassAreRead(): void
    {
        $definition = Bootstrap::getObjectManager()->create(ListingDefinitionProvider::class)->get('product_listing');

        $massActions = array_column($definition->getMassActions(), null, 'type');
        foreach (['delete', 'status', 'attributes'] as $type) {
            $this->assertArrayHasKey($type, $massActions);
        }
        $this->assertStringContainsString('catalog/product/massDelete', $massActions['delete']['url']);
        $this->assertSame(['Enable', 'Disable'], array_column($massActions['status']['actions'], 'label'));
        $this->assertStringContainsString('catalog/product/massStatus', $massActions['status']['actions'][1]['url']);
    }
}
