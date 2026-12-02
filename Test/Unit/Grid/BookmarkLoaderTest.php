<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkInterfaceFactory;
use Magento\Ui\Api\Data\BookmarkSearchResultsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookmarkLoaderTest extends TestCase
{
    #[DataProvider('bookmarkViews')]
    public function testGetBookmarkDataReadsActiveView(string $identifier, array $views, array $data): void
    {
        $bookmark = $this->createBookmark($identifier, true, ['views' => $views]);

        $loader = $this->getLoader([$bookmark]);

        $this->assertSame($data, $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkDataPrefersCurrentCustomViewOverDefault(): void
    {
        $default = $this->createBookmark('default', false, [
            'views' => ['default' => ['data' => ['search' => ['value' => 'default']]]],
        ]);
        $custom = $this->createBookmark('_123', true, [
            'views' => ['_123' => ['data' => ['search' => ['value' => 'custom']]]],
        ]);

        $loader = $this->getLoader([$default, $custom]);

        $this->assertSame(['search' => ['value' => 'custom']], $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkDataReadsDefaultView(): void
    {
        $bookmark = $this->createBookmark('default', false, [
            'views' => ['default' => ['data' => ['search' => ['value' => 'foo']]]],
        ]);

        $loader = $this->getLoader([$bookmark]);

        $this->assertSame(['search' => ['value' => 'foo']], $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkDataReturnsEmptyArrayWhenViewDataIsMissing(): void
    {
        $bookmark = $this->createBookmark('_123', true, ['views' => ['default' => ['data' => ['foo' => 'bar']]]]);

        $loader = $this->getLoader([$bookmark]);

        $this->assertSame([], $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkDataReturnsEmptyArrayWhenViewDataIsInvalid(): void
    {
        $bookmark = $this->createBookmark('_123', true, ['views' => ['_123' => ['data' => 'invalid']]]);

        $loader = $this->getLoader([$bookmark]);

        $this->assertSame([], $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkDataThrowsWhenNoBookmarksExist(): void
    {
        $this->expectException(NoSuchEntityException::class);

        $this->getLoader([])->getBookmarkData('ns');
    }

    #[DataProvider('bookmarkViews')]
    public function testSaveBookmarkMergesIntoActiveView(string $identifier, array $views, array $data): void
    {
        $bookmark = $this->createBookmark($identifier, true, ['views' => $views]);

        $bookmarkRepository = $this->createMock(BookmarkRepositoryInterface::class);
        $bookmarkRepository->expects($this->once())->method('save')->with($bookmark);

        $loader = $this->getLoader([$bookmark], $bookmarkRepository);
        $loader->saveBookmark($bookmark, ['paging' => ['current' => 3]]);

        $data['paging']['current'] = 3;
        $views[$identifier]['data'] = $data;
        $this->assertSame(['views' => $views], $bookmark->getConfig());
    }

    public static function bookmarkViews(): array
    {
        $data = ['paging' => ['current' => 1, 'pageSize' => 20], 'filters' => ['status' => 'pending']];
        $custom = '_1744881654554';

        return [
            'default' => ['default', ['default' => ['data' => $data]], $data],
            'custom' => [$custom, [$custom => ['data' => $data]], $data],
            'custom alongside default' => [
                $custom,
                ['default' => ['data' => ['unrelated' => true]], $custom => ['data' => $data]],
                $data,
            ],
            'custom without data' => [$custom, [$custom => []], []],
        ];
    }

    public function testSaveBookmarkCreatesMissingViewData(): void
    {
        $bookmark = $this->createBookmark('_123', true, []);

        $loader = $this->getLoader([$bookmark]);
        $loader->saveBookmark($bookmark, ['search' => ['value' => 'foo']]);

        $config = $bookmark->getConfig();
        $this->assertSame(['search' => ['value' => 'foo']], $config['views']['_123']['data']);
    }

    public function testSaveBookmarkFallsBackToGivenIdentifier(): void
    {
        $bookmark = $this->createBookmark('', true, []);

        $loader = $this->getLoader([$bookmark]);
        $loader->saveBookmark($bookmark, ['search' => ['value' => 'foo']]);

        $config = $bookmark->getConfig();
        $this->assertSame(['search' => ['value' => 'foo']], $config['views']['default']['data']);
    }

    private function createBookmark(string $identifier, bool $current, array $config): BookmarkInterface
    {
        $bookmark = $this->createStub(BookmarkInterface::class);
        $bookmark->method('getIdentifier')->willReturn($identifier);
        $bookmark->method('isCurrent')->willReturn($current);
        $bookmark->method('getConfig')->willReturnCallback(function () use (&$config) {
            return $config;
        });
        $bookmark->method('setConfig')->willReturnCallback(function ($newConfig) use (&$config, $bookmark) {
            $config = json_decode((string)$newConfig, true);
            return $bookmark;
        });

        return $bookmark;
    }

    /**
     * @param BookmarkInterface[] $bookmarks
     */
    private function getLoader(
        array $bookmarks,
        ?BookmarkRepositoryInterface $bookmarkRepository = null
    ): BookmarkLoader {
        $searchResults = $this->createStub(BookmarkSearchResultsInterface::class);
        $searchResults->method('getTotalCount')->willReturn(count($bookmarks));
        $searchResults->method('getItems')->willReturn($bookmarks);

        $bookmarkManagement = $this->createStub(BookmarkManagementInterface::class);
        $bookmarkManagement->method('loadByNamespace')->willReturn($searchResults);

        return new BookmarkLoader(
            $bookmarkManagement,
            $bookmarkRepository ?? $this->createStub(BookmarkRepositoryInterface::class),
            $this->createStub(BookmarkInterfaceFactory::class),
            new Json(),
            $this->createStub(AdminSession::class),
        );
    }
}
