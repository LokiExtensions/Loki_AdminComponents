<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Test\Unit\Traits\CreateButtonFactory;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\UiComponentButtonsResolver;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use PHPUnit\Framework\TestCase;

class UiComponentButtonsResolverTest extends TestCase
{
    use CreateButtonFactory;

    private array $uiButtons = [];

    public function testListingButtonsBecomeLinkButtonsWithRewrittenUrls(): void
    {
        $definition = new ListingDefinition('cms_page_listing', 'page_id', buttons: [
            'import' => ['name' => 'import', 'label' => 'Import', 'url' => 'https://shop/import', 'class' => '', 'on_click' => '', 'sort_order' => 20],
            'add' => ['name' => 'add', 'label' => 'Add New Page', 'url' => 'https://shop/new', 'class' => 'primary', 'on_click' => '', 'sort_order' => 10],
            'js' => ['name' => 'js', 'label' => 'JS only', 'url' => '', 'class' => '', 'on_click' => 'foo()', 'sort_order' => 30],
        ]);

        $buttons = (new UiComponentButtonsResolver($this->createButtonFactory()))->resolve(
            $this->getRepository($definition)
        );

        $this->assertSame(['add', 'import'], array_keys($buttons));
        $this->assertSame('Add New Page', $buttons['add']->getLabel());
        $this->assertSame('rewritten:https://shop/new', $buttons['add']->getUrl());
        $this->assertSame('redirectAction', $buttons['add']->getMethod());
        $this->assertStringContainsString('primary', $buttons['add']->getCssClass());
    }

    public function testButtonsFromTheBlockArgumentAreAdded(): void
    {
        $this->uiButtons = [
            'add_address' => ['label' => 'Add New Address', 'url' => 'loki_customer/address/form', 'params' => ['parent_id' => 'request:id'], 'class' => 'primary'],
            'invalid' => ['label' => 'No URL'],
        ];

        $buttons = (new UiComponentButtonsResolver($this->createButtonFactory()))->resolve(
            $this->getRepository(new ListingDefinition('customer_address_listing', 'entity_id'))
        );

        $this->assertSame(['add_address'], array_keys($buttons));
        $this->assertSame('rewritten:url:loki_customer/address/form|{"parent_id":"request:id"}', $buttons['add_address']->getUrl());
    }

    public function testAButtonWithOptionsBecomesASplitButton(): void
    {
        $this->uiButtons = [
            'add_product' => [
                'label' => 'Add Product',
                'url' => 'loki_catalog_product/index/form',
                'params' => ['type' => 'simple'],
                'options' => [
                    'virtual' => ['label' => 'Virtual Product', 'url' => 'loki_catalog_product/index/form', 'params' => ['type' => 'virtual']],
                    'invalid' => ['label' => 'No URL'],
                ],
            ],
        ];

        $buttons = (new UiComponentButtonsResolver($this->createButtonFactory()))->resolve(
            $this->getRepository(new ListingDefinition('product_listing', 'entity_id'))
        );

        $subButtons = $buttons['add_product']->getSubButtons();
        $this->assertCount(1, $subButtons);
        $this->assertSame('Virtual Product', $subButtons[0]->getLabel());
        $this->assertSame('rewritten:url:loki_catalog_product/index/form|{"type":"virtual"}', $subButtons[0]->getUrl());
    }

    public function testExistingButtonsAreKept(): void
    {
        $existing = ['new' => $this->createButton('new')];
        $resolver = new UiComponentButtonsResolver($this->createButtonFactory());

        $this->assertSame($existing, $resolver->resolve($this->getRepository(new ListingDefinition('ns', 'id')), $existing));
    }

    public function testGridsWithoutUiComponentAndFormsGetNoButtons(): void
    {
        $resolver = new UiComponentButtonsResolver($this->createButtonFactory());

        $this->assertSame([], $resolver->resolve($this->getRepository(null)));
        $this->assertSame([], $resolver->resolve($this->createStub(FormRepository::class)));
    }

    private function getRepository(?ListingDefinition $definition): GridRepository
    {
        $viewModel = $this->createStub(GridViewModel::class);
        $viewModel->method('getUiDefinition')->willReturn($definition);
        $viewModel->method('rewriteUiUrl')->willReturnCallback(fn (string $url) => 'rewritten:'.$url);
        $viewModel->method('getUiButtonUrl')->willReturnCallback(fn (string $route, array $params) => 'url:'.$route.'|'.json_encode($params));
        $block = (new \ReflectionClass(\Magento\Framework\View\Element\Template::class))->newInstanceWithoutConstructor();
        $block->setData('ui_buttons', $this->uiButtons);
        $viewModel->method('getBlock')->willReturn($block);

        $repository = $this->createStub(GridRepository::class);
        $repository->method('getViewModel')->willReturn($viewModel);

        return $repository;
    }
}
