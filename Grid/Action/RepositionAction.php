<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Action;

use Magento\Framework\Exception\NoSuchEntityException;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\BookmarkLoader;

class RepositionAction implements ActionInterface
{
    public function __construct(
        private BookmarkLoader $bookmarkLoader,
    ) {
    }

    public function execute(GridRepository $gridRepository, array $value): void
    {
        if (empty($value['reposition']) || !is_array($value['reposition'])) {
            return;
        }

        $propertyName = $value['reposition']['property'] ?? null;
        $propertyPosition = $value['reposition']['position'] ?? null;
        if (!is_string($propertyName) || !is_numeric($propertyPosition) || (int)$propertyPosition < 0) {
            return;
        }

        $propertyPosition = (int)$propertyPosition;
        if (false === $this->isAvailableColumn($gridRepository, $propertyName)) {
            return;
        }

        $namespace = $gridRepository->getNamespace();
        if ($namespace === '') {
            $namespace = (string)$gridRepository->getComponent()->getBlock()->getNamespace();
        }

        if (empty($namespace)) {
            return;
        }

        try {
            $bookmarkData = $this->bookmarkLoader->getBookmarkData($namespace);
        } catch (NoSuchEntityException $e) {
            $bookmarkData = [];
        }

        $positions = [];
        if (isset($bookmarkData['positions']) && is_array($bookmarkData['positions'])) {
            $positions = $bookmarkData['positions'];
            $increaseCurrentPosition = false;
            foreach ($positions as $columnName => $position) {
                if ($position === $propertyPosition) {
                    $increaseCurrentPosition = true;
                }

                if ($increaseCurrentPosition) {
                    $positions[$columnName] = ++$position;
                }
            }
        }

        $positions[$propertyName] = $propertyPosition;
        asort($positions);
        $positions = array_reverse($positions);

        $this->bookmarkLoader->saveBookmarkData($namespace, ['positions' => $positions]);
    }

    private function isAvailableColumn(GridRepository $gridRepository, string $propertyName): bool
    {
        $viewModel = $gridRepository->getComponent()->getViewModel();
        if (false === $viewModel instanceof GridViewModel) {
            return false;
        }

        return in_array($propertyName, $viewModel->getAvailableColumnCodes(), true);
    }
}
