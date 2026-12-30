<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\FormDefinition;
use PHPUnit\Framework\TestCase;

class FormDefinitionTest extends TestCase
{
    public function testValuesAreExtractedByPathWithDefaults(): void
    {
        $definition = $this->getDefinition();

        $values = $definition->extractValues([
            'title' => 'Home',
            'customer' => ['firstname' => 'Jane'],
            'store_id' => ['1', 2],
        ]);

        $this->assertSame([
            'title' => 'Home',
            'customer__firstname' => 'Jane',
            'is_active' => '1',
            'store_id' => ['1', '2'],
            'website_ids' => [],
        ], $values);
    }

    public function testScalarMultiselectValuesBecomeLists(): void
    {
        $values = $this->getDefinition()->extractValues(['website_ids' => '1,3']);

        $this->assertSame(['0'], $values['store_id']);
        $this->assertSame(['1', '3'], $values['website_ids']);
    }

    public function testEmptySelectsWithoutCaptionGetTheirFirstOption(): void
    {
        $definition = new FormDefinition('form', 'id', 'id', '', fields: [
            'store' => ['path' => 'store', 'post_name' => 'store', 'form_element' => 'select', 'empty_option' => '', 'options' => [['value' => '1', 'label' => 'Luma'], ['value' => '2', 'label' => 'Hyva']]],
            'theme' => ['path' => 'theme', 'post_name' => 'theme', 'form_element' => 'select', 'empty_option' => '-- Please Select --', 'options' => [['value' => '3', 'label' => 'Luma']]],
            'group' => ['path' => 'group', 'post_name' => 'group', 'form_element' => 'select', 'empty_option' => '', 'options' => [['value' => '1', 'label' => 'General']]],
        ]);

        $this->assertSame(['store' => '1', 'theme' => null, 'group' => '2'], $definition->extractValues(['group' => '2']));
    }

    public function testUseDefaultNamesAndStatesAreCollectedFromServiceFields(): void
    {
        $definition = new FormDefinition('form', 'id', 'id', '', fields: [
            'name' => ['path' => 'name', 'post_name' => 'product[name]', 'has_service' => true, 'use_default' => true,
                'use_default_name' => 'name'],
            'meta_title' => ['path' => 'meta_title', 'post_name' => 'product[meta_title]', 'has_service' => true,
                'use_default' => false, 'use_default_name' => 'meta_title'],
            'sku' => ['path' => 'sku', 'post_name' => 'product[sku]', 'has_service' => false, 'use_default' => false,
                'use_default_name' => ''],
            'legacy' => ['path' => 'legacy', 'post_name' => 'legacy'],
        ]);

        self::assertSame(['name' => 'name', 'meta_title' => 'meta_title'], $definition->getUseDefaultNames());
        self::assertSame(['name' => true, 'meta_title' => false], $definition->getUseDefaultStates());
    }

    public function testPostNamesByFieldCode(): void
    {
        $this->assertSame([
            'title' => 'title',
            'customer__firstname' => 'customer[firstname]',
            'is_active' => 'is_active',
            'store_id' => 'store_id',
            'website_ids' => 'website_ids',
        ], $this->getDefinition()->getPostNames());
    }

    public function testExtraDataIsAllProviderDataWithoutTheFieldPaths(): void
    {
        $extraData = $this->getDefinition()->extractExtraData([
            'title' => 'Title',
            'page_id' => '5',
            'customer' => ['firstname' => 'John', 'group_id' => '1', 'addresses' => [['city' => 'Utrecht']]],
            'links' => ['related' => []],
            'store_id' => ['1'],
        ]);

        $this->assertSame([
            'page_id' => '5',
            'customer' => ['group_id' => '1', 'addresses' => [['city' => 'Utrecht']]],
            'links' => ['related' => []],
        ], $extraData);
    }

    public function testWithoutRemovesFieldsetsWithTheirChildFieldsetsAndFields(): void
    {
        $definition = new FormDefinition('product_form', 'entity_id', 'id', 'https://shop/save', fieldsets: [
            'general' => ['code' => 'general', 'parent' => 'base'],
            'downloadable' => ['code' => 'downloadable', 'parent' => 'base'],
            'container_links' => ['code' => 'container_links', 'parent' => 'downloadable'],
            'container_link_title' => ['code' => 'container_link_title', 'parent' => 'container_links'],
        ], fields: [
            'name' => ['path' => 'product.name', 'post_name' => 'product[name]', 'fieldset' => 'general'],
            'category_ids' => ['path' => 'product.category_ids', 'post_name' => 'product[category_ids]', 'fieldset' => 'general'],
            'is_downloadable' => ['path' => 'is_downloadable', 'post_name' => 'is_downloadable', 'fieldset' => 'downloadable'],
            'links_title' => ['path' => 'product.links_title', 'post_name' => 'product[links_title]', 'fieldset' => 'container_link_title'],
        ], buttons: ['save' => ['label' => 'Save']]);

        $without = $definition->without(['downloadable'], ['category_ids']);

        $this->assertSame(['general'], array_keys($without->getFieldsets()));
        $this->assertSame(['name'], array_keys($without->getFields()));
        $this->assertSame(['save' => ['label' => 'Save']], $without->getButtons());
        $this->assertSame('https://shop/save', $without->getSubmitUrl());
        $this->assertSame(
            ['product' => ['category_ids' => ['3']]],
            $without->extractExtraData(['product' => ['name' => 'Shirt', 'category_ids' => ['3']]])
        );
        $this->assertSame($definition, $definition->without([]));
    }

    private function getDefinition(): FormDefinition
    {
        return new FormDefinition('cms_page_form', 'page_id', 'page_id', 'https://shop/save', fields: [
            'title' => ['path' => 'title', 'post_name' => 'title'],
            'customer__firstname' => ['path' => 'customer.firstname', 'post_name' => 'customer[firstname]'],
            'is_active' => ['path' => 'is_active', 'post_name' => 'is_active', 'default' => '1'],
            'store_id' => ['path' => 'store_id', 'post_name' => 'store_id', 'default' => '0', 'form_element' => 'multiselect'],
            'website_ids' => ['path' => 'website_ids', 'post_name' => 'website_ids', 'form_element' => 'multiselect'],
        ]);
    }
}
