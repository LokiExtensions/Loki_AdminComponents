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
