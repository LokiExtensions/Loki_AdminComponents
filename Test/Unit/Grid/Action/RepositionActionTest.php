<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Action;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\Action\RepositionAction;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\Components\Component\Component;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RepositionActionTest extends TestCase
{
    #[DataProvider('getInvalidRepositions')]
    public function testInvalidRepositionIsIgnored(mixed $reposition): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->expects($this->never())->method('saveBookmarkData');

        $this->execute($bookmarkLoader, $reposition);
    }

    public static function getInvalidRepositions(): array
    {
        return [
            'not an array' => ['foo'],
            'unknown column' => [['property' => 'password_hash', 'position' => 1]],
            'non-string property' => [['property' => ['name'], 'position' => 1]],
            'non-numeric position' => [['property' => 'name', 'position' => 'foo']],
            'negative position' => [['property' => 'name', 'position' => -1]],
        ];
    }

    public function testValidRepositionIsSavedInTheLiveState(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willThrowException(new NoSuchEntityException());
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')
            ->with('ns', ['positions' => ['name' => 2]]);

        $this->execute($bookmarkLoader, ['property' => 'name', 'position' => '2']);
    }

    public function testRepositionShiftsTheOtherColumns(): void
    {
        $bookmarkLoader = $this->createMock(BookmarkLoader::class);
        $bookmarkLoader->method('getBookmarkData')->willReturn([
            'positions' => ['email' => 0, 'name' => 1],
        ]);

        $savedData = null;
        $bookmarkLoader->expects($this->once())->method('saveBookmarkData')
            ->willReturnCallback(function (string $namespace, array $data) use (&$savedData) {
                $savedData = $data;
            });

        $this->execute($bookmarkLoader, ['property' => 'name', 'position' => '0']);

        $this->assertSame(0, $savedData['positions']['name']);
        $this->assertSame(1, $savedData['positions']['email']);
    }

    private function execute(BookmarkLoader $bookmarkLoader, mixed $reposition): void
    {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData('namespace', 'ns');

        $viewModel = $this->createStub(GridViewModel::class);
        $viewModel->method('getAvailableColumnCodes')->willReturn(['name', 'email']);

        $component = $this->createStub(Component::class);
        $component->method('getViewModel')->willReturn($viewModel);
        $component->method('getBlock')->willReturn($block);

        $repository = $this->createStub(GridRepository::class);
        $repository->method('getComponent')->willReturn($component);
        $repository->method('getNamespace')->willReturn('ns');

        (new RepositionAction($bookmarkLoader))->execute($repository, ['reposition' => $reposition]);
    }
}
