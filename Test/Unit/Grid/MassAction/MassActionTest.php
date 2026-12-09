<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\MassAction;

use Loki\AdminComponents\Grid\MassAction\MassAction;
use Magento\Framework\UrlFactory;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

class MassActionTest extends TestCase
{
    public function testRoutePathsAreTurnedIntoUrls(): void
    {
        $this->assertSame('url:cms/page/massDelete', $this->create('cms/page/massDelete')->getUrl());
    }

    public function testAbsoluteUrlsAreKept(): void
    {
        $url = 'https://shop.test/admin/cms/page/massDelete/key/abc/';

        $this->assertSame($url, $this->create($url)->getUrl());
        $this->assertSame('', $this->create('')->getUrl());
    }

    public function testConfirmAndSubActions(): void
    {
        $massAction = $this->create('', [
            'confirm' => 'Sure?',
            'actions' => [
                ['label' => 'Pending', 'url' => 'https://shop.test/admin/status/pending/'],
                ['url' => 'no-label'],
                'invalid',
            ],
        ]);

        $this->assertSame('Sure?', $massAction->getConfirm());
        $subActions = $massAction->getSubActions();
        $this->assertCount(1, $subActions);
        $this->assertSame('Pending', $subActions[0]->getLabel());
        $this->assertSame('https://shop.test/admin/status/pending/', $subActions[0]->getUrl());
        $this->assertSame('', $this->create('x', ['confirm' => ['message' => 'array']])->getConfirm());
    }

    private function create(string $url, array $data = []): MassAction
    {
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(fn ($path) => 'url:'.$path);

        $urlFactory = $this->createStub(UrlFactory::class);
        $urlFactory->method('create')->willReturn($urlBuilder);

        return new MassAction($urlFactory, 'Label', $url, [], $data);
    }
}
