<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterfaceFactory as BookmarkFactory;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkSearchResultsInterface;
use Magento\Backend\Model\Auth\Session as AdminSession;

class BookmarkLoader
{
    public function __construct(
        private BookmarkManagementInterface $bookmarkManagement,
        private BookmarkRepositoryInterface $bookmarkRepository,
        private BookmarkFactory $bookmarkFactory,
        private SerializerInterface $serializer,
        private AdminSession $adminSession,
    ) {
    }

    public function getBookmark(string $namespace, string $identifier = 'default'): BookmarkInterface
    {
        /** @var BookmarkSearchResultsInterface $bookmarks */
        $bookmarks = $this->bookmarkManagement->loadByNamespace($namespace);
        if ($bookmarks->getTotalCount() < 1) {
            // @todo: Find out how to add new entries to table `ui_bookmark` without actual UiComponent XML
            throw new NoSuchEntityException();
        }

        foreach ($bookmarks->getItems() as $bookmark) {
            if ($bookmark->isCurrent()) {
                return $bookmark;
            }
        }

        foreach ($bookmarks->getItems() as $bookmark) {
            if ($bookmark->getIdentifier() === $identifier) {
                return $bookmark;
            }
        }

        throw new NoSuchEntityException();
    }

    public function getBookmarkData(string $namespace, string $identifier = 'default'): array
    {
        $bookmark = $this->getBookmark($namespace, $identifier);
        $config = $bookmark->getConfig();
        $identifier = $this->resolveViewIdentifier($bookmark, $identifier);

        return $this->getViewData($config, $identifier);
    }

    public function saveBookmark(BookmarkInterface $bookmark, array $data, string $identifier = 'default'): void
    {
        $config = $bookmark->getConfig();
        $identifier = $this->resolveViewIdentifier($bookmark, $identifier);
        $existingData = $this->getViewData($config, $identifier);
        $config['views'][$identifier]['data'] = array_replace_recursive($existingData, $data);

        $bookmark->setConfig($this->serializer->serialize($config));
        $this->bookmarkRepository->save($bookmark);
    }

    public function createBookmark(string $namespace, array $data, string $identifier = 'default'): void
    {
        $config = [
            'views' => [
                $identifier => [
                    'data' => $data,
                ]
            ]
        ];

        $bookmark = $this->bookmarkFactory->create();
        $bookmark->setIdentifier($identifier);
        $bookmark->setNamespace($namespace);
        $bookmark->setCurrent(true);
        $bookmark->setTitle('Default');
        $bookmark->setUserId($this->adminSession->getUser()->getId());
        $bookmark->setConfig($this->serializer->serialize($config));
        $this->bookmarkRepository->save($bookmark);
    }

    private function resolveViewIdentifier(BookmarkInterface $bookmark, string $fallback): string
    {
        $identifier = (string)$bookmark->getIdentifier();

        return $identifier !== '' ? $identifier : $fallback;
    }

    private function getViewData(array $config, string $identifier): array
    {
        $data = $config['views'][$identifier]['data'] ?? [];

        return is_array($data) ? $data : [];
    }
}
