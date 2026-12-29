<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\Test\Unit\Traits\CreateButtonFactory;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\UiFormButtonsResolver;
use Loki\AdminComponents\UiComponent\FormDefinition;
use Loki\AdminComponents\UiComponent\ParamResolver;
use Loki\AdminComponents\UiComponent\UiFormProvider;
use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Loki\Components\Component\ComponentViewModelInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class UiFormButtonsResolverTest extends TestCase
{
    use CreateButtonFactory;

    public function testCoreFormButtonsBecomeLokiButtons(): void
    {
        $buttons = $this->getResolver()->resolve($this->getRepository([
            'back' => $this->button('back', 'Back', onClick: "location.href = 'https://shop/admin/cms/page/';"),
            'delete' => $this->button('delete', 'Delete Page', onClick: "deleteConfirm('Are you sure you want to do this?', 'https://shop/admin/cms/page/delete/page_id/2/', {\"data\": {}})"),
            'save' => $this->button('save', 'Save', 'save primary', [['action' => 'save', 'redirect' => false, 'data' => []]], [
                'save_and_duplicate' => $this->button('save_and_duplicate', 'Save & Duplicate', actions: [['action' => 'save', 'redirect' => true, 'data' => ['back' => 'duplicate']]]),
                'save_and_close' => $this->button('save_and_close', 'Save & Close', actions: [['action' => 'save', 'redirect' => true, 'data' => []]]),
            ]),
            'reset' => $this->button('reset', 'Reset'),
            'custom' => $this->button('custom', 'Without behaviour'),
        ]));

        $this->assertSame(['back', 'delete', 'save', 'reset'], array_keys($buttons));

        $this->assertSame('redirectAction', $buttons['back']->getMethod());
        $this->assertSame('rewritten:https://shop/admin/cms/page/', $buttons['back']->getUrl());

        $this->assertSame('uiPostAction', $buttons['delete']->getMethod());
        $this->assertSame('https://shop/admin/cms/page/delete/page_id/2/', $buttons['delete']->getUrl());
        $this->assertSame(['confirm' => 'Are you sure you want to do this?'], $buttons['delete']->getAttributes());

        $this->assertSame('uiSaveAction', $buttons['save']->getMethod());
        $this->assertSame(['redirect' => '0', 'params' => '{}'], $buttons['save']->getAttributes());
        $this->assertStringContainsString('primary', $buttons['save']->getCssClass());
        $subButtons = $buttons['save']->getSubButtons();
        $this->assertCount(2, $subButtons);
        $this->assertSame(['redirect' => '1', 'params' => '{"back":"duplicate"}'], $subButtons[0]->getAttributes());
        $this->assertSame('Save & Close', $subButtons[1]->getLabel());

        $this->assertSame('uiResetAction', $buttons['reset']->getMethod());
    }

    public function testDeleteConfirmWithoutPostDataNavigatesAfterConfirmationLikeTheCore(): void
    {
        $buttons = $this->getResolver()->resolve($this->getRepository([
            'invalidateToken' => $this->button('invalidateToken', 'Force Sign-In', onClick: 'deleteConfirm("Sure?", "https://shop/admin/customer/customer/invalidateToken/customer_id/1/")'),
            'escaped' => $this->button('escaped', 'Escaped', onClick: "deleteConfirm('It\\'s gone', 'https://shop/admin/escaped/')"),
            'delete' => array_merge($this->button('delete', 'Delete Customer', 'delete'), ['url' => 'https://shop/admin/customer/index/delete/id/1/']),
        ]));

        $this->assertSame('redirectAction', $buttons['invalidateToken']->getMethod());
        $this->assertSame('https://shop/admin/customer/customer/invalidateToken/customer_id/1/', $buttons['invalidateToken']->getUrl());
        $this->assertSame(['confirm' => 'Sure?'], $buttons['invalidateToken']->getAttributes());
        $this->assertSame('https://shop/admin/escaped/', $buttons['escaped']->getUrl());
        $this->assertSame(['confirm' => "It's gone"], $buttons['escaped']->getAttributes());
        $this->assertSame('uiPostAction', $buttons['delete']->getMethod());
        $this->assertSame('https://shop/admin/customer/index/delete/id/1/', $buttons['delete']->getUrl());
        $this->assertSame(['confirm' => 'Are you sure you want to do this?'], $buttons['delete']->getAttributes());
    }

    public function testJavaScriptEscapedConfirmationMessagesAreDecoded(): void
    {
        $buttons = $this->getResolver()->resolve($this->getRepository([
            'invalidateToken' => $this->button('invalidateToken', 'Force Sign-In', onClick: 'deleteConfirm("Revoke\u0020the\u0020customer\u0026\u0023039\u003Bs\u0020tokens\u003F\u0020\uD83D\uDE00", "https://shop/admin/revoke/")'),
        ]));

        $this->assertSame(['confirm' => "Revoke the customer's tokens? \u{1F600}"], $buttons['invalidateToken']->getAttributes());
    }

    public function testOtherRepositoriesAndExistingButtonsAreLeftAlone(): void
    {
        $existing = ['new' => $this->createButton('new')];
        $resolver = $this->getResolver();

        $this->assertSame($existing, $resolver->resolve($this->getRepository([]), $existing));
        $this->assertSame([], $resolver->resolve($this->createStub(GridRepository::class)));

        $repository = $this->createStub(FormRepository::class);
        $repository->method('isUiForm')->willReturn(false);
        $this->assertSame([], $resolver->resolve($repository));
    }

    private function button(
        string $name,
        string $label,
        string $class = '',
        array $actions = [],
        array $options = [],
        string $onClick = ''
    ): array {
        return [
            'name' => $name,
            'label' => $label,
            'class' => $class,
            'sort_order' => 0,
            'on_click' => $onClick,
            'url' => '',
            'actions' => $actions,
            'options' => $options,
        ];
    }

    public function testButtonsOfTheBlockArgumentUiButtonsAreAddedAsLinks(): void
    {
        $buttons = $this->getResolver()->resolve($this->getRepository(
            ['back' => $this->button('back', 'Back', onClick: "location.href = 'https://shop/admin/catalog/product/';")],
            ['ui_buttons' => [
                'core_editor' => ['label' => 'Open in Core Editor', 'url' => 'catalog/product/edit', 'params' => ['id' => 'request:id']],
                'invalid' => ['label' => 'Without URL'],
            ]]
        ));

        $this->assertSame(['back', 'core_editor'], array_keys($buttons));
        $this->assertSame('redirectAction', $buttons['core_editor']->getMethod());
        $this->assertSame('url:catalog/product/edit:{"id":"7"}', $buttons['core_editor']->getUrl());
        $this->assertSame('Open in Core Editor', $buttons['core_editor']->getLabel());
    }

    private function getResolver(): UiFormButtonsResolver
    {
        $rewriter = $this->createStub(UiUrlRewriter::class);
        $rewriter->method('rewriteUrl')->willReturnCallback(fn (string $url) => 'rewritten:'.$url);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(fn (string $name) => $name === 'id' ? '7' : null);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            fn (string $route, array $params = []) => 'url:'.$route.':'.json_encode($params)
        );

        return new UiFormButtonsResolver(
            $this->createButtonFactory(),
            $rewriter,
            new ParamResolver($request),
            $urlBuilder
        );
    }

    private function getRepository(array $buttons, array $blockData = []): FormRepository
    {
        $definition = new FormDefinition('cms_page_form', 'page_id', 'page_id', '', buttons: $buttons);
        $handler = $this->createStub(UiFormHandler::class);
        $handler->method('getDefinition')->willReturn($definition);

        $repository = $this->createStub(FormRepository::class);
        $repository->method('isUiForm')->willReturn(true);
        $repository->method('getProviderHandler')->willReturn($handler);
        $repository->method('getProvider')->willReturn(new UiFormProvider('cms_page_form'));

        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnCallback(fn (string $key = '') => $blockData[$key] ?? null);
        $viewModel = $this->createStub(ComponentViewModelInterface::class);
        $viewModel->method('getBlock')->willReturn($block);
        $repository->method('getViewModel')->willReturn($viewModel);

        return $repository;
    }
}
