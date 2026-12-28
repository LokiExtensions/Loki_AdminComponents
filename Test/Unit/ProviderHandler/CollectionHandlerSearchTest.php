<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ProviderHandler;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\ProviderHandler\CollectionHandler;
use Loki\AdminComponents\Test\Unit\Stub\ReadOnlyGridState;
use Loki\AdminComponents\Util\AbstractEntityColumnLoader;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CollectionHandlerSearchTest extends TestCase
{
    use ReadOnlyGridState;

    public function testSearchWildcardsAreEscaped(): void
    {
        $gridState = $this->createStub(GridState::class);
        $gridState->method('getLimit')->willReturn(20);
        $gridState->method('getPage')->willReturn(1);
        $gridState->method('getSearch')->willReturn('50%_off');
        $gridState->method('getSearchableFields')->willReturn(['name']);
        $gridState->method('getFilters')->willReturn([]);

        $collection = $this->createMock(AbstractDb::class);
        $collection->expects($this->once())
            ->method('addFieldToFilter')
            ->with(['name'], [['like' => '%50\%\_off%']]);
        $collection->method('getSize')->willReturn(0);
        $collection->method('getItems')->willReturn([]);

        $this->assertSame([], $this->getHandler()->getItems($collection, $gridState));
    }

    public function testFailingQueryResetsSearchAndFilters(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');
        $gridState = $this->createReadOnlyGridState($bookmarkLoader, [
            'ns.search' => 'foo',
            'ns.searchable_fields' => 'unknown_column',
        ]);

        $collection = $this->createStub(AbstractDb::class);
        $collection->method('getSize')->willThrowException(new \RuntimeException('Unknown column'));

        $messageManager = $this->createMock(MessageManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $this->assertSame([], $this->getHandler($messageManager, $logger)->getItems($collection, $gridState));
        $this->assertSame('', $gridState->getSearch());
    }

    private function getHandler(
        ?MessageManagerInterface $messageManager = null,
        ?LoggerInterface $logger = null
    ): CollectionHandler {
        return new CollectionHandler(
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(AbstractEntityColumnLoader::class),
            new DbHelper($this->createStub(ResourceConnection::class), ''),
            $messageManager ?? $this->createStub(MessageManagerInterface::class),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }
}
