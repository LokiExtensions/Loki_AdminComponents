<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\UiComponent;

use Loki\AdminComponents\UiComponent\FormDefinitionProvider;
use Loki\AdminComponents\UiComponent\ListingLoader;
use Magento\Catalog\Controller\Adminhtml\Product\Builder as ProductBuilder;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Loki\AdminComponents\Test\Fixture\CmsPage as PageFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class FormDefinitionReaderTest extends AbstractBackendController
{
    public function testCmsPageFormIsReadFromTheUiComponentXml(): void
    {
        $definition = $this->getProvider()->get('cms_page_form', 'cms/page');

        $this->assertSame('page_id', $definition->getPrimaryFieldName());
        $this->assertSame('page_id', $definition->getRequestFieldName());
        $this->assertStringContainsString('/cms/page/save/', $definition->getSubmitUrl());

        $fieldsets = $definition->getFieldsets();
        $this->assertSame('Content', $fieldsets['content']['label']);
        $this->assertSame('Search Engine Optimization', $fieldsets['search_engine_optimisation']['label']);
        $this->assertTrue($fieldsets['content']['collapsible']);
        $this->assertFalse($fieldsets['content']['opened']);
        $this->assertFalse($fieldsets['general']['collapsible']);
        $this->assertTrue($fieldsets['general']['opened']);

        $fields = $definition->getFields();
        $this->assertFalse($fields['page_id']['visible']);
        $this->assertSame('switch', $fields['is_active']['field_type']);
        $this->assertSame(['true' => '1', 'false' => '0'], $fields['is_active']['value_map']);
        $this->assertSame('1', (string)$fields['is_active']['default']);
        $this->assertTrue($fields['title']['required']);
        $this->assertSame('general', $fields['title']['fieldset']);
        $this->assertSame('multiselect', $fields['store_id']['field_type']);
        $this->assertSame('storeviews', $fields['store_id']['name']);
        $this->assertSame('store_id', $fields['store_id']['post_name']);
        $this->assertTrue($fields['store_id']['required']);
        $this->assertSame('select', $fields['page_layout']['field_type']);
        $this->assertNotEmpty($fields['page_layout']['options']);
        $this->assertSame('textarea', $fields['meta_keywords']['field_type']);
        $this->assertSame('editor', $fields['content']['field_type']);
        $this->assertSame('date', $fields['custom_theme_from']['field_type']);
        $this->assertSame('layout_update_selected', $fields['layout_update_selected']['path']);

        $buttons = $definition->getButtons();
        $this->assertSame(['back', 'save'], array_keys($buttons));
        $this->assertStringContainsString('/cms/page/', $buttons['back']['on_click']);
        $this->assertSame([['action' => 'save', 'redirect' => false, 'data' => [], 'url' => '']], $buttons['save']['actions']);
        $this->assertSame(['back' => 'duplicate'], $buttons['save']['options']['save_and_duplicate']['actions'][0]['data']);
    }

    #[DbIsolation(true)]
    #[DataFixture(PageFixture::class, ['title' => 'Loki form page', 'identifier' => 'loki-form-page', 'active' => false], 'page')]
    public function testValuesComeFromTheCoreDataProviderAndUrlsFromTheCoreRoute(): void
    {
        $page = DataFixtureStorageManager::getStorage()->get('page');
        $this->getRequest()->setParam('page_id', $page->getId());

        $provider = $this->getProvider();
        $values = $provider->getValues('cms_page_form', (int)$page->getId(), 'cms/page');

        $this->assertSame('Loki form page', $values['title']);
        $this->assertSame('loki-form-page', $values['identifier']);
        $this->assertSame((string)$page->getId(), (string)$values['page_id']);
        $this->assertEquals(0, $values['is_active']);
        $this->assertIsArray($values['store_id']);

        $buttons = $provider->get('cms_page_form', 'cms/page')->getButtons();
        $this->assertArrayHasKey('delete', $buttons);
        $this->assertStringContainsString('/cms/page/delete/page_id/'.$page->getId().'/', $buttons['delete']['on_click']);
    }

    public function testNewItemsGetTheDefaultValues(): void
    {
        $values = $this->getProvider()->getValues('cms_page_form', null, 'cms/page');

        $this->assertSame('1', (string)$values['is_active']);
        $this->assertSame(['0'], $values['store_id']);
        $this->assertNull($values['title']);
    }

    #[DbIsolation(true)]
    public function testFieldsetsOfATabsLayoutAreScopedByTheirName(): void
    {
        $fields = $this->getProvider()->get('customer_form', 'customer/index')->getFields();

        $this->assertSame('customer.firstname', $fields['customer__firstname']['path']);
        $this->assertSame('customer[firstname]', $fields['customer__firstname']['post_name']);
        $this->assertSame('customer[group_id]', $fields['customer__group_id']['post_name']);
        $this->assertSame(
            'customer[extension_attributes][assistance_allowed]',
            $fields['customer__extension_attributes__assistance_allowed']['post_name'] ?? 'customer[extension_attributes][assistance_allowed]'
        );
        $this->assertSame('input', $fields['customer__email']['field_type']);
    }

    public function testAddressFormHasMultilineStreetDependentRegionAndAjaxSave(): void
    {
        $definition = $this->getProvider()->get('customer_address_form', 'customer/address');
        $fields = $definition->getFields();

        $this->assertTrue($definition->isAjaxSave());
        $this->assertSame('Are you sure you want to delete this address?', $definition->getDeleteConfirmationMessage());

        $this->assertSame('street[0]', $fields['street__0']['post_name']);
        $this->assertSame('street[1]', $fields['street__1']['post_name']);
        $this->assertSame('Street Address', $fields['street__0']['label']);
        $this->assertTrue($fields['street__0']['required']);

        $this->assertSame('dependent_select', $fields['region_id']['field_type']);
        $this->assertSame('country_id', $fields['region_id']['filter_by']['source']);
        $this->assertSame('country_id', $fields['region_id']['filter_by']['field']);
        $this->assertContains('US', $fields['region_id']['filter_by']['required_values']);
        $this->assertNotContains('NL', $fields['region_id']['filter_by']['required_values']);
        $this->assertSame('region', $fields['region_id']['custom_entry']);
        $this->assertFalse($fields['region']['visible']);
        $this->assertSame('Please select a region, state or province.', $fields['region_id']['empty_option']);
        $this->assertSame('US', current(array_filter(
            $fields['region_id']['options'],
            fn (array $option) => $option['label'] === 'Michigan'
        ))['country_id']);

        $buttons = $definition->getButtons();
        $this->assertSame('closeModal', $buttons['cancel']['actions'][0]['action']);
    }

    #[DbIsolation(true)]
    #[DataFixture(ProductFixture::class, ['sku' => 'loki-form-product', 'price' => 12.5], 'product')]
    public function testProductFormIsReadWithoutTheRootScopeDynamicRowsAndConfigurableSaveHandler(): void
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $request = $this->getRequest();
        $request->setParams(['id' => $product->getId()]);
        Bootstrap::getObjectManager()->get(ProductBuilder::class)->build($request);

        $provider = $this->getProvider();
        $definition = $provider->get('product_form', 'catalog/product');
        $fields = $definition->getFields();
        $fieldsets = $definition->getFieldsets();

        $this->assertSame('product.name', $fields['product__name']['path']);
        $this->assertSame('product[name]', $fields['product__name']['post_name']);
        $this->assertSame('product[stock_data][min_qty]', $fields['product__stock_data__min_qty']['post_name']);
        $this->assertArrayNotHasKey('product__price_qty', $fields);
        $this->assertSame([], array_filter(array_keys($fields), fn (string $code) => str_starts_with($code, 'data__')));
        $this->assertSame('Advanced Pricing', $fieldsets['advanced-pricing']['label']);
        $this->assertSame('Advanced Inventory', $fieldsets['stock_data']['label']);
        $this->assertSame('downloadable', $fieldsets['container_links']['parent']);
        $this->assertStringContainsString(
            '/catalog/product/save/id/'.$product->getId().'/type/simple/',
            $definition->getSubmitUrl()
        );
        $this->assertSame('save', $definition->getButtons()['save']['actions'][0]['action']);

        $data = $provider->getData('product_form', (int)$product->getId(), 'catalog/product');
        $values = $definition->extractValues($data);
        $this->assertSame('loki-form-product', $values['product__sku']);
        $extraData = $definition->extractExtraData($data);
        $this->assertArrayNotHasKey('sku', $extraData['product']);
        $this->assertArrayHasKey('tier_price', $extraData['product']);
        $this->assertArrayHasKey('links', $extraData);
    }

    private function getProvider(): FormDefinitionProvider
    {
        $om = Bootstrap::getObjectManager();
        return $om->create(FormDefinitionProvider::class, [
            'componentLoader' => $om->create(ListingLoader::class),
        ]);
    }
}
