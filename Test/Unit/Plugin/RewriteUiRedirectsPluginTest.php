<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Plugin;

use Loki\AdminComponents\Plugin\RewriteUiRedirectsPlugin;
use Loki\AdminComponents\UiComponent\UiUrlResolver;
use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Redirect;
use PHPUnit\Framework\TestCase;

class RewriteUiRedirectsPluginTest extends TestCase
{
    public function testPathOfALokiPostIsRewritten(): void
    {
        $plugin = $this->getPlugin(true, '1');

        $this->assertSame(
            ['loki_cms_page/index/form', ['page_id' => 5]],
            $plugin->beforeSetPath($this->createStub(Redirect::class), '*/*/edit', ['page_id' => 5])
        );
        $this->assertSame(
            ['*/*/delete', []],
            $plugin->beforeSetPath($this->createStub(Redirect::class), '*/*/delete')
        );
    }

    public function testRequestsWithoutTheLokiMarkerAreNotRewritten(): void
    {
        foreach ([[true, null], [false, '1'], [true, '0']] as [$isPost, $marker]) {
            $this->assertSame(
                ['*/*/edit', []],
                $this->getPlugin($isPost, $marker)->beforeSetPath($this->createStub(Redirect::class), '*/*/edit')
            );
        }
    }

    public function testUrlsAreRewritten(): void
    {
        $resolver = $this->createStub(UiUrlResolver::class);
        $resolver->method('rewriteUrl')->willReturn('rewritten');
        $plugin = $this->getPlugin(true, '1', $resolver);

        $this->assertSame(['rewritten'], $plugin->beforeSetUrl($this->createStub(Redirect::class), 'https://shop/admin/cms/page/'));
    }

    private function getPlugin(bool $isPost, ?string $marker, ?UiUrlResolver $resolver = null): RewriteUiRedirectsPlugin
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('isPost')->willReturn($isPost);
        $request->method('getParam')->willReturnCallback(fn ($name) => $name === 'loki_ui' ? $marker : null);
        $request->method('getRouteName')->willReturn('cms');
        $request->method('getControllerName')->willReturn('page');
        $request->method('getActionName')->willReturn('save');

        $rewriter = new UiUrlRewriter($resolver ?? $this->createStub(UiUrlResolver::class), [
            'cms/page/edit' => 'loki_cms_page/index/form',
        ]);

        return new RewriteUiRedirectsPlugin($request, $rewriter);
    }
}
