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

    public function testGetBookmarkDataPrefersTheCurrentBookmarkOfTheCoreGrid(): void
    {
        $view = $this->createBookmark('default', true, [
            'views' => ['default' => ['data' => ['search' => ['value' => 'saved view']]]],
        ]);
        $current = $this->createBookmark('current', false, [
            'current' => ['search' => ['value' => 'live state']],
        ]);

        $loader = $this->getLoader([$view, $current]);

        $this->assertSame(['search' => ['value' => 'live state']], $loader->getBookmarkData('ns'));
    }

    public function testGetBookmarkIgnoresTheCurrentBookmark(): void
    {
        $current = $this->createBookmark('current', true, ['current' => []]);
        $view = $this->createBookmark('default', false, ['views' => ['default' => ['data' => []]]]);

        $this->assertSame($view, $this->getLoader([$current, $view])->getBookmark('ns'));
    }

    public function testSaveBookmarkDataMergesIntoTheCurrentBookmarkAndLeavesViewsIntact(): void
    {
        $viewConfig = ['views' => ['default' => ['data' => ['search' => ['value' => 'saved view']]]]];
        $view = $this->createBookmark('default', true, $viewConfig);
        $current = $this->createBookmark('current', false, [
            'current' => [
                'search' => ['value' => 'old'],
                'columns' => ['title' => ['visible' => true, 'sorting' => 'asc']],
                'filters' => ['applied' => ['placeholder' => true, 'title' => 'x']],
            ],
        ]);

        $bookmarkRepository = $this->createMock(BookmarkRepositoryInterface::class);
        $bookmarkRepository->expects($this->once())->method('save')->with($current);

        $loader = $this->getLoader([$view, $current], $bookmarkRepository);
        $loader->saveBookmarkData('ns', [
            'search' => ['value' => 'new'],
            'columns' => ['title' => ['sorting' => false]],
            'filters' => null,
        ]);

        $this->assertSame([
            'current' => [
                'search' => ['value' => 'new'],
                'columns' => ['title' => ['visible' => true, 'sorting' => false]],
            ],
        ], $current->getConfig());
        $this->assertSame($viewConfig, $view->getConfig());
    }

    public function testSaveBookmarkDataReplacesLists(): void
    {
        $current = $this->createBookmark('current', false, ['current' => ['ids' => [1, 2, 3]]]);

        $loader = $this->getLoader([$current]);
        $loader->saveBookmarkData('ns', ['ids' => [4]]);

        $this->assertSame(['current' => ['ids' => [4]]], $current->getConfig());
    }

    public function testSaveBookmarkDataCreatesTheCurrentBookmarkFromTheActiveView(): void
    {
        $view = $this->createBookmark('_1', true, ['views' => ['_1' => ['data' => ['search' => ['value' => 'a']]]]]);
        $created = $this->createBookmark('', false, []);

        $loader = $this->getLoader([$view], null, $created);
        $loader->saveBookmarkData('ns', ['paging' => ['current' => 2]]);

        $this->assertSame(
            ['current' => ['search' => ['value' => 'a'], 'paging' => ['current' => 2]]],
            $created->getConfig()
        );
    }

    public function testGetViewsListsTheSavedViewsWithADefaultView(): void
    {
        $custom = $this->createBookmark('_1', true, [
            'views' => ['_1' => ['label' => 'Disabled pages', 'editable' => true, 'data' => []]],
        ]);
        $current = $this->createBookmark('current', false, ['current' => []]);

        $views = $this->getLoader([$custom, $current])->getViews('ns');

        $this->assertSame(['default', '_1'], array_keys($views));
        $this->assertFalse($views['default']['current']);
        $this->assertFalse($views['default']['editable']);
        $this->assertSame('Disabled pages', $views['_1']['label']);
        $this->assertTrue($views['_1']['current']);
        $this->assertTrue($views['_1']['editable']);
        $this->assertSame('_1', $this->getLoader([$custom, $current])->getActiveViewIdentifier('ns'));
    }

    public function testSwitchViewActivatesTheViewAndCopiesItsDataIntoTheLiveState(): void
    {
        $default = $this->createBookmark('default', true, ['views' => ['default' => ['data' => ['a' => 1]]]]);
        $custom = $this->createBookmark('_1', false, ['views' => ['_1' => ['data' => ['b' => 2]]]]);
        $current = $this->createBookmark('current', false, ['current' => ['a' => 1]]);

        $loader = $this->getLoader([$default, $custom, $current]);

        $this->assertTrue($loader->switchView('ns', '_1'));
        $this->assertFalse($default->isCurrent());
        $this->assertTrue($custom->isCurrent());
        $this->assertSame(['current' => ['b' => 2]], $current->getConfig());
        $this->assertFalse($loader->switchView('ns', 'unknown'));
    }

    public function testSaveViewStoresTheLiveStateAsAnEditableView(): void
    {
        $default = $this->createBookmark('default', true, ['views' => ['default' => ['data' => []]]]);
        $current = $this->createBookmark('current', false, ['current' => ['search' => ['value' => 'x']]]);
        $created = $this->createBookmark('', false, []);

        $loader = $this->getLoader([$default, $current], null, $created);
        $identifier = $loader->saveView('ns', ' My view ', '_42');

        $this->assertSame('_42', $identifier);
        $config = $created->getConfig();
        $this->assertSame('My view', $config['views']['_42']['label']);
        $this->assertTrue($config['views']['_42']['editable']);
        $this->assertSame(['search' => ['value' => 'x']], $config['views']['_42']['data']);
        $this->assertFalse($default->isCurrent());
    }

    public function testSaveViewRejectsAnEmptyLabelAndReservedIdentifiers(): void
    {
        $loader = $this->getLoader([]);

        foreach ([['', null], ['Label', 'default'], ['Label', 'current']] as [$label, $identifier]) {
            try {
                $loader->saveView('ns', $label, $identifier);
                $this->fail('Expected an exception for "'.$label.'" / "'.$identifier.'"');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDeleteViewRemovesOnlyEditableViews(): void
    {
        $default = $this->createBookmark('default', false, ['views' => ['default' => ['data' => ['a' => 1]]]]);
        $custom = $this->createBookmark('_1', true, ['views' => ['_1' => ['data' => []]]]);

        $bookmarkRepository = $this->createMock(BookmarkRepositoryInterface::class);
        $bookmarkRepository->expects($this->once())->method('delete')->with($custom);

        $created = $this->createBookmark('', false, []);
        $loader = $this->getLoader([$default, $custom], $bookmarkRepository, $created);

        $this->assertFalse($loader->deleteView('ns', 'default'));
        $this->assertFalse($loader->deleteView('ns', 'current'));
        $this->assertTrue($loader->deleteView('ns', '_1'));
        $this->assertTrue($default->isCurrent());
        $this->assertSame(['current' => ['a' => 1]], $created->getConfig());
    }

    private function createBookmark(string $identifier, bool $current, array $config): BookmarkInterface
    {
        $bookmark = $this->createStub(BookmarkInterface::class);
        $bookmark->method('getIdentifier')->willReturnCallback(function () use (&$identifier) {
            return $identifier;
        });
        $bookmark->method('setIdentifier')->willReturnCallback(function ($newIdentifier) use (&$identifier, $bookmark) {
            $identifier = (string)$newIdentifier;
            return $bookmark;
        });
        $bookmark->method('isCurrent')->willReturnCallback(function () use (&$current) {
            return $current;
        });
        $bookmark->method('setCurrent')->willReturnCallback(function ($newCurrent) use (&$current, $bookmark) {
            $current = (bool)$newCurrent;
            return $bookmark;
        });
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
        ?BookmarkRepositoryInterface $bookmarkRepository = null,
        ?BookmarkInterface $newBookmark = null
    ): BookmarkLoader {
        $searchResults = $this->createStub(BookmarkSearchResultsInterface::class);
        $searchResults->method('getTotalCount')->willReturn(count($bookmarks));
        $searchResults->method('getItems')->willReturn($bookmarks);

        $bookmarkManagement = $this->createStub(BookmarkManagementInterface::class);
        $bookmarkManagement->method('loadByNamespace')->willReturn($searchResults);

        $bookmarkFactory = $this->createStub(BookmarkInterfaceFactory::class);
        if ($newBookmark !== null) {
            $bookmarkFactory->method('create')->willReturn($newBookmark);
        }

        $user = $this->createStub(\Magento\User\Model\User::class);
        $user->method('getId')->willReturn(1);
        $adminSession = $this->createStub(AdminSession::class);
        $adminSession->method('__call')->willReturnCallback(fn ($method) => $method === 'getUser' ? $user : null);

        return new BookmarkLoader(
            $bookmarkManagement,
            $bookmarkRepository ?? $this->createStub(BookmarkRepositoryInterface::class),
            $bookmarkFactory,
            new Json(),
            $adminSession,
        );
    }
}
