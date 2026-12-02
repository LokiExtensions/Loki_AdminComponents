<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkInterfaceFactory as BookmarkFactory;
use Magento\Ui\Api\Data\BookmarkSearchResultsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookmarkLoaderTest extends TestCase
{
    #[DataProvider('getBookmarkConfigs')]
    public function testReadsCurrentBookmarkData(string $identifier, array $config, array $expected): void
    {
        $bookmark = $this->createStub(BookmarkInterface::class);
        $bookmark->method('isCurrent')->willReturn(true);
        $bookmark->method('getIdentifier')->willReturn($identifier);
        $bookmark->method('getConfig')->willReturn($config);

        $defaultBookmark = $this->createStub(BookmarkInterface::class);
        $defaultBookmark->method('isCurrent')->willReturn(false);
        $defaultBookmark->method('getIdentifier')->willReturn('default');

        $bookmarks = $this->createStub(BookmarkSearchResultsInterface::class);
        $bookmarks->method('getTotalCount')->willReturn(2);
        $bookmarks->method('getItems')->willReturn([$defaultBookmark, $bookmark]);

        $management = $this->createMock(BookmarkManagementInterface::class);
        $management->expects($this->once())->method('loadByNamespace')->with('sales_order_grid')->willReturn($bookmarks);

        $loader = new BookmarkLoader(
            $management,
            $this->createStub(BookmarkRepositoryInterface::class),
            $this->createStub(BookmarkFactory::class),
            $this->createStub(SerializerInterface::class),
            $this->createStub(AdminSession::class)
        );

        $this->assertSame($expected, $loader->getBookmarkData('sales_order_grid'));
    }

    #[DataProvider('getBookmarkConfigs')]
    public function testSavesDataToBookmarkIdentifier(string $identifier, array $config, array $existingData): void
    {
        $data = ['paging' => ['current' => 3]];
        $expectedConfig = $config;
        $expectedConfig['views'][$identifier]['data'] = array_replace_recursive($existingData, $data);
        $serializedConfig = json_encode($expectedConfig, JSON_THROW_ON_ERROR);

        $bookmark = $this->createMock(BookmarkInterface::class);
        $bookmark->method('getIdentifier')->willReturn($identifier);
        $bookmark->method('getConfig')->willReturn($config);
        $bookmark->expects($this->once())->method('setConfig')->with($serializedConfig)->willReturnSelf();

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects($this->once())->method('serialize')->with($expectedConfig)->willReturn($serializedConfig);

        $repository = $this->createMock(BookmarkRepositoryInterface::class);
        $repository->expects($this->once())->method('save')->with($bookmark);

        $loader = new BookmarkLoader(
            $this->createStub(BookmarkManagementInterface::class),
            $repository,
            $this->createStub(BookmarkFactory::class),
            $serializer,
            $this->createStub(AdminSession::class)
        );

        $loader->saveBookmark($bookmark, $data);
    }

    public static function getBookmarkConfigs(): array
    {
        $data = ['paging' => ['current' => 1, 'pageSize' => 20], 'filters' => ['status' => 'pending']];

        return [
            'default view' => ['default', ['views' => ['default' => ['data' => $data]]], $data],
            'custom current view' => ['_1744881654554', ['views' => ['_1744881654554' => ['data' => $data]]], $data],
            'custom view alongside default data' => [
                '_1744881654554',
                ['views' => ['_1744881654554' => ['data' => $data], 'default' => ['data' => ['unrelated' => true]]]],
                $data,
            ],
            'custom view without data' => ['_1744881654554', ['views' => ['_1744881654554' => []]], []],
        ];
    }
}
