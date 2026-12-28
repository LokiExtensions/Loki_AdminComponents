<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ProviderHandler;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Column\ColumnFactory;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State as GridState;
use Loki\AdminComponents\Test\Unit\Stub\ReadOnlyGridState;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Loki\AdminComponents\UiComponent\ListingLoader;
use Loki\AdminComponents\UiComponent\MuiParamsBuilder;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UiComponentHandlerTest extends TestCase
{
    use ReadOnlyGridState;

    public function testMatchesOnlyUiComponentProviders(): void
    {
        $handler = $this->getHandler();

        $this->assertTrue($handler->match(new UiComponentProvider('cms_page_listing')));
        $this->assertFalse($handler->match(new \stdClass()));
    }

    public function testGetItemsLoadsTheListingWithTheGridStateAndSetsTheTotal(): void
    {
        $listing = $this->createStub(UiComponentInterface::class);
        $listingLoader = $this->createMock(ListingLoader::class);
        $listingLoader->expects($this->once())->method('load')
            ->with('cms_page_listing', ['search' => 'about'])
            ->willReturn($listing);
        $listingLoader->method('getDataSourceData')->with($listing)->willReturn([
            'totalRecords' => 42,
            'items' => [
                ['page_id' => '1', 'title' => 'Home'],
                ['page_id' => '2', 'title' => 'About', 'id' => 'custom'],
                'invalid',
            ],
        ]);

        $gridState = $this->createMock(GridState::class);
        $gridState->expects($this->once())->method('setTotalItems')->with(42);

        $items = $this->getHandler($listingLoader)->getItems(new UiComponentProvider('cms_page_listing'), $gridState);

        $this->assertCount(2, $items);
        $this->assertSame('1', $items[0]->getId());
        $this->assertSame('Home', $items[0]->getData('title'));
        $this->assertSame('custom', $items[1]->getId());
    }

    public function testGetItemsIsEmptyWithoutPermission(): void
    {
        $listingLoader = $this->createMock(ListingLoader::class);
        $listingLoader->expects($this->never())->method('load');

        $items = $this->getHandler($listingLoader, false)->getItems(
            new UiComponentProvider('cms_page_listing'),
            $this->createStub(GridState::class)
        );

        $this->assertSame([], $items);
    }

    public function testGetItemsResetsTheStateWhenLoadingFails(): void
    {
        $listingLoader = $this->createStub(ListingLoader::class);
        $listingLoader->method('load')->willThrowException(new \RuntimeException('Broken filter'));

        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');
        $gridState = $this->createReadOnlyGridState($bookmarkLoader, ['ns.search' => 'example']);

        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())->method('addErrorMessage');

        $items = $this->getHandler($listingLoader, true, $messageManager)->getItems(
            new UiComponentProvider('cms_page_listing'),
            $gridState
        );

        $this->assertSame([], $items);
        $this->assertSame('', $gridState->getSearch());
    }

    public function testColumnsAndPrimaryKeyComeFromTheListingDefinition(): void
    {
        $handler = $this->getHandler();
        $provider = new UiComponentProvider('cms_page_listing');

        $columns = $handler->getColumns($provider);

        $this->assertSame(['page_id', 'title'], array_keys($columns));
        $this->assertSame('Title', $columns['title']->getLabel());
        $this->assertSame('page_id', $handler->getPrimaryKey($provider));
        $this->assertFalse($handler->getResourceModelClass($provider));
    }

    public function testWritingIsLeftToTheCoreControllers(): void
    {
        $this->expectException(LocalizedException::class);

        $this->getHandler()->saveItem(new UiComponentProvider('cms_page_listing'), new DataObject());
    }

    public function testNonUiProvidersAreRejected(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->getHandler()->getColumns(new \stdClass());
    }

    private function getHandler(
        ?ListingLoader $listingLoader = null,
        bool $allowed = true,
        ?ManagerInterface $messageManager = null
    ): UiComponentHandler {
        $definition = new ListingDefinition(
            'cms_page_listing',
            'page_id',
            'Magento_Cms::page',
            [
                'page_id' => ['code' => 'page_id', 'label' => 'ID'],
                'title' => ['code' => 'title', 'label' => 'Title'],
            ]
        );

        $definitionProvider = $this->createStub(ListingDefinitionProvider::class);
        $definitionProvider->method('get')->willReturn($definition);

        $paramsBuilder = $this->createStub(MuiParamsBuilder::class);
        $paramsBuilder->method('build')->willReturn(['search' => 'about']);

        $columnFactory = $this->createStub(ColumnFactory::class);
        $columnFactory->method('create')->willReturnCallback(fn (array $data) => new Column($data));

        $dataObjectFactory = $this->createStub(DataObjectFactory::class);
        $dataObjectFactory->method('create')->willReturnCallback(
            fn (array $arguments = []) => new DataObject($arguments['data'] ?? [])
        );

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return new UiComponentHandler(
            $listingLoader ?? $this->createStub(ListingLoader::class),
            $definitionProvider,
            $paramsBuilder,
            $columnFactory,
            $dataObjectFactory,
            $this->createStub(FilterBuilder::class),
            $authorization,
            $messageManager ?? $this->createStub(ManagerInterface::class),
            $this->createStub(LoggerInterface::class),
        );
    }
}
