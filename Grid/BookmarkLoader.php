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
    public const CURRENT_IDENTIFIER = 'current';
    public const DEFAULT_IDENTIFIER = 'default';

    public function __construct(
        private BookmarkManagementInterface $bookmarkManagement,
        private BookmarkRepositoryInterface $bookmarkRepository,
        private BookmarkFactory $bookmarkFactory,
        private SerializerInterface $serializer,
        private AdminSession $adminSession,
    ) {
    }

    /**
     * Returns the active view bookmark (the view flagged as current)
     */
    public function getBookmark(string $namespace, string $identifier = self::DEFAULT_IDENTIFIER): BookmarkInterface
    {
        $views = $this->getViewBookmarks($namespace);
        if (empty($views)) {
            throw new NoSuchEntityException();
        }

        foreach ($views as $bookmark) {
            if ($bookmark->isCurrent()) {
                return $bookmark;
            }
        }

        foreach ($views as $bookmark) {
            if ($bookmark->getIdentifier() === $identifier) {
                return $bookmark;
            }
        }

        throw new NoSuchEntityException();
    }

    /**
     * Returns the live grid state, like the core UI grid reads it: the "current" bookmark first, then the data of
     * the active view
     */
    public function getBookmarkData(string $namespace, string $identifier = self::DEFAULT_IDENTIFIER): array
    {
        $currentBookmark = $this->getCurrentBookmark($namespace);
        if ($currentBookmark instanceof BookmarkInterface) {
            $data = $currentBookmark->getConfig()[self::CURRENT_IDENTIFIER] ?? [];
            return is_array($data) ? $data : [];
        }

        $bookmark = $this->getBookmark($namespace, $identifier);
        return $this->getViewData($bookmark->getConfig(), $this->resolveViewIdentifier($bookmark, $identifier));
    }

    /**
     * Merges data into the live grid state (the "current" bookmark), like mui/bookmark/save does. A value of null
     * removes the key.
     */
    public function saveBookmarkData(string $namespace, array $data): void
    {
        try {
            $existingData = $this->getBookmarkData($namespace);
        } catch (NoSuchEntityException) {
            $existingData = [];
        }

        $mergedData = $this->merge($existingData, $data);
        $bookmark = $this->getCurrentBookmark($namespace);
        if (false === $bookmark instanceof BookmarkInterface) {
            $bookmark = $this->createBookmarkObject($namespace, self::CURRENT_IDENTIFIER, null);
        }

        $bookmark->setConfig($this->serializer->serialize([self::CURRENT_IDENTIFIER => $mergedData]));
        $this->bookmarkRepository->save($bookmark);
    }

    /**
     * @return array<string, array{identifier: string, label: string, editable: bool, current: bool}>
     */
    public function getViews(string $namespace): array
    {
        $views = [];
        foreach ($this->getViewBookmarks($namespace) as $bookmark) {
            $identifier = (string)$bookmark->getIdentifier();
            $viewConfig = $bookmark->getConfig()['views'][$identifier] ?? [];
            $label = (string)($viewConfig['label'] ?? $bookmark->getTitle());
            $views[$identifier] = [
                'identifier' => $identifier,
                'label' => $label !== '' ? $label : $identifier,
                'editable' => (bool)($viewConfig['editable'] ?? ($identifier !== self::DEFAULT_IDENTIFIER)),
                'current' => (bool)$bookmark->isCurrent(),
            ];
        }

        if (false === isset($views[self::DEFAULT_IDENTIFIER])) {
            $views = [self::DEFAULT_IDENTIFIER => [
                'identifier' => self::DEFAULT_IDENTIFIER,
                'label' => (string)__('Default View'),
                'editable' => false,
                'current' => empty(array_filter($views, fn ($view) => $view['current'])),
            ]] + $views;
        }

        return $views;
    }

    public function getActiveViewIdentifier(string $namespace): string
    {
        foreach ($this->getViews($namespace) as $view) {
            if ($view['current']) {
                return $view['identifier'];
            }
        }

        return self::DEFAULT_IDENTIFIER;
    }

    /**
     * Activates a view and copies its data into the live state, like mui/bookmark/save with "activeIndex"
     */
    public function switchView(string $namespace, string $identifier): bool
    {
        $views = $this->getViewBookmarks($namespace);
        $isImplicitDefault = $identifier === self::DEFAULT_IDENTIFIER && false === isset($views[$identifier]);
        if (false === isset($views[$identifier]) && false === $isImplicitDefault) {
            return false;
        }

        foreach ($views as $viewIdentifier => $bookmark) {
            $bookmark->setCurrent($viewIdentifier === $identifier);
            $this->bookmarkRepository->save($bookmark);
        }

        $viewData = $isImplicitDefault ? [] : $this->getViewData($views[$identifier]->getConfig(), $identifier);
        $bookmark = $this->getCurrentBookmark($namespace);
        if (false === $bookmark instanceof BookmarkInterface) {
            $bookmark = $this->createBookmarkObject($namespace, self::CURRENT_IDENTIFIER, null);
        }

        $bookmark->setConfig($this->serializer->serialize([self::CURRENT_IDENTIFIER => $viewData]));
        $this->bookmarkRepository->save($bookmark);

        return true;
    }

    /**
     * Saves the live state as a view, like mui/bookmark/save with "views"
     */
    public function saveView(string $namespace, string $label, ?string $identifier = null): string
    {
        $label = trim($label, " \n\r\t\v\x00");
        if ($label === '') {
            throw new \InvalidArgumentException('A view requires a label');
        }

        try {
            $data = $this->getBookmarkData($namespace);
        } catch (NoSuchEntityException) {
            $data = [];
        }

        $views = $this->getViewBookmarks($namespace);
        if ($identifier === null || $identifier === '') {
            $identifier = '_'.(int)(microtime(true) * 1000);
        }

        if ($identifier === self::CURRENT_IDENTIFIER || $identifier === self::DEFAULT_IDENTIFIER) {
            throw new \InvalidArgumentException('The view "'.$identifier.'" can not be overwritten');
        }

        $bookmark = $views[$identifier] ?? $this->createBookmarkObject($namespace, $identifier, $label);
        $bookmark->setTitle($label);
        $bookmark->setConfig($this->serializer->serialize([
            'views' => [
                $identifier => [
                    'label' => $label,
                    'index' => $identifier,
                    'editable' => true,
                    'data' => $data,
                    'value' => $label,
                ],
            ],
        ]));
        $this->bookmarkRepository->save($bookmark);

        foreach ($this->getViewBookmarks($namespace) as $viewIdentifier => $viewBookmark) {
            $viewBookmark->setCurrent($viewIdentifier === $identifier);
            $this->bookmarkRepository->save($viewBookmark);
        }

        return $identifier;
    }

    public function deleteView(string $namespace, string $identifier): bool
    {
        if ($identifier === self::DEFAULT_IDENTIFIER || $identifier === self::CURRENT_IDENTIFIER) {
            return false;
        }

        $views = $this->getViewBookmarks($namespace);
        if (false === isset($views[$identifier])) {
            return false;
        }

        $wasCurrent = $views[$identifier]->isCurrent();
        $this->bookmarkRepository->delete($views[$identifier]);
        if ($wasCurrent && isset($views[self::DEFAULT_IDENTIFIER])) {
            $this->switchView($namespace, self::DEFAULT_IDENTIFIER);
        }

        return true;
    }

    /**
     * @deprecated Use saveBookmarkData() to save the live state like the core UI grid does
     */
    public function saveBookmark(
        BookmarkInterface $bookmark,
        array $data,
        string $identifier = self::DEFAULT_IDENTIFIER
    ): void {
        $config = $bookmark->getConfig();
        $identifier = $this->resolveViewIdentifier($bookmark, $identifier);
        $existingData = $this->getViewData($config, $identifier);
        $config['views'][$identifier]['data'] = array_replace_recursive($existingData, $data);
        $bookmark->setConfig($this->serializer->serialize($config));
        $this->bookmarkRepository->save($bookmark);
    }

    /**
     * @deprecated Use saveBookmarkData() to save the live state like the core UI grid does
     */
    public function createBookmark(string $namespace, array $data, string $identifier = self::DEFAULT_IDENTIFIER): void
    {
        $bookmark = $this->createBookmarkObject($namespace, $identifier, 'Default');
        $bookmark->setCurrent(true);
        $bookmark->setConfig($this->serializer->serialize(['views' => [$identifier => ['data' => $data]]]));
        $this->bookmarkRepository->save($bookmark);
    }

    private function getCurrentBookmark(string $namespace): ?BookmarkInterface
    {
        foreach ($this->loadBookmarks($namespace) as $bookmark) {
            if ($bookmark->getIdentifier() === self::CURRENT_IDENTIFIER) {
                return $bookmark;
            }
        }

        return null;
    }

    /**
     * @return array<string, BookmarkInterface>
     */
    private function getViewBookmarks(string $namespace): array
    {
        $views = [];
        foreach ($this->loadBookmarks($namespace) as $bookmark) {
            $identifier = (string)$bookmark->getIdentifier();
            if ($identifier === self::CURRENT_IDENTIFIER) {
                continue;
            }

            $views[$identifier] = $bookmark;
        }

        return $views;
    }

    /**
     * @return BookmarkInterface[]
     */
    private function loadBookmarks(string $namespace): array
    {
        /** @var BookmarkSearchResultsInterface $bookmarks */
        $bookmarks = $this->bookmarkManagement->loadByNamespace($namespace);
        if ($bookmarks->getTotalCount() < 1) {
            return [];
        }

        return $bookmarks->getItems();
    }

    private function createBookmarkObject(string $namespace, string $identifier, ?string $title): BookmarkInterface
    {
        $bookmark = $this->bookmarkFactory->create();
        $bookmark->setIdentifier($identifier);
        $bookmark->setNamespace($namespace);
        $bookmark->setTitle($title);
        $bookmark->setUserId($this->adminSession->getUser()->getId());

        return $bookmark;
    }

    private function merge(array $base, array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value === null) {
                unset($base[$key]);
                continue;
            }

            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && $value !== [] && false === array_is_list($value)) {
                $base[$key] = $this->merge($base[$key], $value);
                continue;
            }

            $base[$key] = $value;
        }

        return $base;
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
