<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\UiUrlResolver;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use PHPUnit\Framework\TestCase;

class UiUrlResolverTest extends TestCase
{
    public function testResolvePathReplacesWildcardsWithTheRouteBase(): void
    {
        $this->assertSame(
            'url:cms/page/new|[]',
            $this->getResolver()->resolvePath('*/*/new', 'cms/page')
        );
    }

    public function testResolvePathAppliesRewrites(): void
    {
        $this->assertSame(
            'url:loki_admin_cms_page/index/form|{"id":"5"}',
            $this->getResolver()->resolvePath(
                '*/*/edit',
                'cms/page',
                ['cms/page/edit' => 'loki_admin_cms_page/index/form'],
                ['id' => '5']
            )
        );
    }

    public function testRewriteUrlRewritesAnAbsoluteAdminUrl(): void
    {
        $this->assertSame(
            'url:loki_admin_cms_page/index/form|{"page_id":"3"}',
            $this->getResolver()->rewriteUrl(
                'https://shop.test/admin/cms/page/edit/page_id/3/key/abc123/',
                ['cms/page/edit' => 'loki_admin_cms_page/index/form']
            )
        );
    }

    public function testRewriteUrlKeepsUrlsWithoutAMatchingRewrite(): void
    {
        $url = 'https://shop.test/admin/cms/page/delete/page_id/3/';

        $this->assertSame($url, $this->getResolver()->rewriteUrl($url, ['cms/page/edit' => 'loki/index/form']));
        $this->assertSame($url, $this->getResolver()->rewriteUrl($url, []));
        $this->assertSame('https://other.test/', $this->getResolver()->rewriteUrl('https://other.test/', ['a' => 'b']));
    }

    public function testParseUrlReturnsTheRoutePathAndParameters(): void
    {
        $this->assertSame(
            ['sales/order/view', ['order_id' => '7', '_query' => ['a' => 'b']]],
            $this->getResolver()->parseUrl('https://shop.test/admin/sales/order/view/order_id/7/?a=b')
        );
        $this->assertSame(['sales/index/index', []], $this->getResolver()->parseUrl('/admin/sales'));
        $this->assertNull($this->getResolver()->parseUrl('https://shop.test/customer/account/'));
    }

    private function getResolver(): UiUrlResolver
    {
        $backendUrl = $this->createStub(BackendUrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            fn ($path, $params = []) => 'url:'.$path.'|'.json_encode($params)
        );

        $frontNameResolver = $this->createStub(FrontNameResolver::class);
        $frontNameResolver->method('getFrontName')->willReturn('admin');

        return new UiUrlResolver($backendUrl, $frontNameResolver);
    }
}
