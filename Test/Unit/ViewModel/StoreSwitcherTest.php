<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ViewModel;

use Loki\AdminComponents\ViewModel\StoreSwitcher;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\TestCase;

final class StoreSwitcherTest extends TestCase
{
    public function testSingleStoreModeHasNoSwitcher(): void
    {
        self::assertSame([], $this->createSwitcher(true, 0)->getOptions());
    }

    public function testOptionsListAllStoreViewsFollowedByTheHierarchy(): void
    {
        $options = $this->createSwitcher(false, 0)->getOptions();

        self::assertSame(
            [['all', 'All Store Views', true], ['website', 'Main Website', false], ['group', 'Main Group', false],
                ['store', 'English', false], ['store', 'Dutch', false]],
            array_map(static fn (array $o) => [$o['type'], $o['label'], $o['selected']], $options)
        );
    }

    public function testStoreViewsAreSelectableAndLinkToTheCurrentPage(): void
    {
        $options = $this->createSwitcher(false, 3)->getOptions();

        self::assertSame('page?store=0', $options[0]['url']);
        self::assertSame('', $options[1]['url']);
        self::assertSame('', $options[2]['url']);
        self::assertSame('page?store=2', $options[3]['url']);
        self::assertSame('page?store=3', $options[4]['url']);
        self::assertSame([false, false, false, false, true], array_column($options, 'selected'));
    }

    public function testAnUnknownStoreParameterSelectsAllStoreViews(): void
    {
        $options = $this->createSwitcher(false, 99)->getOptions();

        self::assertTrue($options[0]['selected']);
    }

    private function createSwitcher(bool $singleStoreMode, int $currentStore): StoreSwitcher
    {
        $english = $this->createStub(Store::class);
        $english->method('getId')->willReturn(2);
        $english->method('getName')->willReturn('English');
        $dutch = $this->createStub(Store::class);
        $dutch->method('getId')->willReturn(3);
        $dutch->method('getName')->willReturn('Dutch');
        $group = $this->createStub(Group::class);
        $group->method('getName')->willReturn('Main Group');
        $group->method('getStores')->willReturn([$english, $dutch]);
        $website = $this->createStub(Website::class);
        $website->method('getName')->willReturn('Main Website');
        $website->method('getGroups')->willReturn([$group]);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('isSingleStoreMode')->willReturn($singleStoreMode);
        $storeManager->method('getWebsites')->willReturn([$website]);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params) => 'page?store=' . $params['store']
        );

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn((string)$currentStore);

        return new StoreSwitcher($storeManager, $url, $request);
    }
}
