<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Composer\InstalledVersions;
use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkInterfaceFactory;
use PHPUnit\Framework\TestCase;

final class BookmarkLoaderTest extends TestCase
{
    use TestTrait;

    public function testChangingOneColumnPositionLeavesEveryOtherPositionAndViewIntact(): void
    {
        if (!class_exists(BookmarkInterfaceFactory::class)) {
            require_once InstalledVersions::getRootPackage()['install_path'] . '/dev/tests/unit/framework/bootstrap.php';
        }

        $loader = new BookmarkLoader(
            $this->createStub(BookmarkManagementInterface::class),
            $this->createStub(BookmarkRepositoryInterface::class),
            $this->createStub(BookmarkInterfaceFactory::class),
            new Json(),
            $this->createStub(AdminSession::class)
        );

        $this->forAll(Generators::choose(1, 25), Generators::nat(), Generators::nat())
            ->then(function (int $count, int $index, int $viewId) use ($loader): void {
                $custom = '_' . $viewId;
                $positions = [];
                for ($i = 0; $i < $count; ++$i) {
                    $positions['column_' . $i] = $i;
                }

                $config = ['views' => [
                    'default' => ['data' => ['positions' => $positions]],
                    $custom => ['data' => ['positions' => $positions]],
                ]];
                $column = 'column_' . ($index % $count);
                $bookmark = $this->createMock(BookmarkInterface::class);
                $bookmark->method('getConfig')->willReturn($config);
                $bookmark->method('getIdentifier')->willReturn($custom);
                $config['views'][$custom]['data']['positions'][$column] = $count;
                $bookmark->expects($this->once())->method('setConfig')->with($this->callback(
                    static fn (string $json): bool => json_decode($json, true, 512, JSON_THROW_ON_ERROR) === $config
                ))->willReturnSelf();

                $loader->saveBookmark($bookmark, ['positions' => [$column => $count]]);
            });
    }
}
