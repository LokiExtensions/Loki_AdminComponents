<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Grid;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\Action\RepositionAction;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State;
use Loki\Components\Component\Component;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\View\Element\Template;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkInterfaceFactory;
use Magento\User\Test\Fixture\User;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class BookmarkPersistenceTest extends TestCase
{
    private const NAMESPACE = 'loki_bookmark_persistence_test';

    #[DbIsolation(true)]
    #[DataFixture(User::class, as: 'owner')]
    #[DataFixture(User::class, as: 'other')]
    public function testGridChangesPersistInTheLiveStateOfTheCurrentAdminAndLeaveViewsIntact(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $owner = $fixtures->get('owner');
        $defaultData = ['columns' => ['id' => ['visible' => 1]]];
        $customData = [
            'columns' => ['id' => ['visible' => 1], 'name' => ['visible' => 0]],
            'positions' => ['id' => 0, 'name' => 1],
            'search' => ['value' => 'saved search'],
        ];
        $otherData = ['search' => ['value' => 'other admin']];
        $other = $this->bookmark((int)$fixtures->get('other')->getId(), '_custom', true, $otherData);
        $default = $this->bookmark((int)$owner->getId(), 'default', false, $defaultData);
        $custom = $this->bookmark((int)$owner->getId(), '_custom', true, $customData);

        $session = $om->get(Session::class);
        $previousUser = $session->getUser();
        $session->setUser($owner);
        try {
            $state = $om->create(State::class, ['namespace' => self::NAMESPACE]);
            $state->setActiveColumns(['name'], ['id', 'name']);
            $om->get(RepositionAction::class)->execute($this->gridRepository(), [
                'reposition' => ['property' => 'name', 'position' => 0],
            ]);

            $repository = $om->get(BookmarkRepositoryInterface::class);
            $current = $om->get(BookmarkManagementInterface::class)
                ->getByIdentifierNamespace(BookmarkLoader::CURRENT_IDENTIFIER, self::NAMESPACE);
            $this->assertNotNull($current);
            $this->assertSame((int)$owner->getId(), (int)$current->getUserId());

            $saved = $current->getConfig()['current'];
            $this->assertSame(['id' => ['visible' => 0], 'name' => ['visible' => 1]], $saved['columns']);
            $this->assertSame(0, $saved['positions']['name']);
            $this->assertSame(1, $saved['positions']['id']);
            $this->assertSame($customData['search'], $saved['search']);
            $this->assertSame($saved, $om->create(BookmarkLoader::class)->getBookmarkData(self::NAMESPACE));

            $this->assertSame($custom->getConfig(), $repository->getById($custom->getId())->getConfig());
            $this->assertSame($default->getConfig(), $repository->getById($default->getId())->getConfig());
            $this->assertSame($other->getConfig(), $repository->getById($other->getId())->getConfig());
        } finally {
            $session->setUser($previousUser);
        }
    }

    private function bookmark(int $userId, string $identifier, bool $current, array $data): BookmarkInterface
    {
        $om = Bootstrap::getObjectManager();
        $bookmark = $om->get(BookmarkInterfaceFactory::class)->create();
        $bookmark->setUserId($userId);
        $bookmark->setNamespace(self::NAMESPACE);
        $bookmark->setIdentifier($identifier);
        $bookmark->setTitle($identifier);
        $bookmark->setCurrent($current);
        $bookmark->setConfig($om->get(SerializerInterface::class)->serialize([
            'views' => [$identifier => ['data' => $data]],
        ]));
        return $om->get(BookmarkRepositoryInterface::class)->save($bookmark);
    }

    private function gridRepository(): GridRepository
    {
        $block = Bootstrap::getObjectManager()->create(Template::class);
        $block->setData('namespace', self::NAMESPACE);
        $viewModel = $this->createStub(GridViewModel::class);
        $viewModel->method('getAvailableColumnCodes')->willReturn(['id', 'name']);
        $component = $this->createStub(Component::class);
        $component->method('getBlock')->willReturn($block);
        $component->method('getViewModel')->willReturn($viewModel);
        $repository = $this->createStub(GridRepository::class);
        $repository->method('getComponent')->willReturn($component);
        return $repository;
    }
}
