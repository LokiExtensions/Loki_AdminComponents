<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\UiUrlResolver;
use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use PHPUnit\Framework\TestCase;

class UiUrlRewriterTest extends TestCase
{
    public function testRewritePathResolvesWildcardsAgainstTheCurrentRoute(): void
    {
        $rewriter = $this->getRewriter();

        $this->assertSame('loki_cms_page/index/form', $rewriter->rewritePath('*/*/edit', 'cms/page/save'));
        $this->assertSame('loki_cms_page/index/index', $rewriter->rewritePath('*/*/', 'cms/page/massDisable'));
        $this->assertSame('loki_cms_page/index/index', $rewriter->rewritePath('cms/page', 'admin/dashboard/index'));
        $this->assertNull($rewriter->rewritePath('*/*/delete', 'cms/page/save'));
        $this->assertNull($rewriter->rewritePath('*/*/edit', 'cms/block/save'));
    }

    public function testRewritesFromDiAndBlockAreMerged(): void
    {
        $rewrites = $this->getRewriter()->getRewrites(['cms/page/edit' => 'custom/page/edit']);

        $this->assertSame('custom/page/edit', $rewrites['cms/page/edit']);
        $this->assertSame('loki_cms_page/index/index', $rewrites['cms/page/index']);
        $this->assertArrayNotHasKey('empty/route/path', $rewrites);
    }

    public function testRewriteUrlUsesTheResolver(): void
    {
        $resolver = $this->createMock(UiUrlResolver::class);
        $resolver->expects($this->once())->method('rewriteUrl')
            ->with('https://shop/admin/cms/page/edit/', $this->arrayHasKey('cms/page/edit'))
            ->willReturn('https://shop/admin/loki_cms_page/index/form/');

        $rewriter = new UiUrlRewriter($resolver, ['cms/page/edit' => 'loki_cms_page/index/form']);

        $this->assertSame('https://shop/admin/loki_cms_page/index/form/', $rewriter->rewriteUrl('https://shop/admin/cms/page/edit/'));
    }

    private function getRewriter(): UiUrlRewriter
    {
        return new UiUrlRewriter($this->createStub(UiUrlResolver::class), [
            'cms/page/index' => 'loki_cms_page/index/index',
            'cms/page/edit' => 'loki_cms_page/index/form',
            'empty/route/path' => '',
        ]);
    }
}
