<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Action;

use InvalidArgumentException;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\BookmarkLoader;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;

class ViewAction implements ActionInterface
{
    public function __construct(
        private readonly BookmarkLoader $bookmarkLoader,
        private readonly MessageManagerInterface $messageManager,
    ) {
    }

    public function execute(GridRepository $gridRepository, array $value): void
    {
        if (!isset($value['view']) || !is_array($value['view'])) {
            return;
        }

        $namespace = $gridRepository->getNamespace();
        $action = $value['view']['action'] ?? '';
        $identifier = $value['view']['identifier'] ?? '';
        $label = $value['view']['label'] ?? '';
        if ($namespace === '' || !is_string($action) || !is_string($identifier) || !is_string($label)) {
            return;
        }

        $changed = false;
        try {
            $changed = match ($action) {
                'switch' => $this->bookmarkLoader->switchView($namespace, $identifier),
                'save' => $this->bookmarkLoader->saveView($namespace, $label, $identifier ?: null) !== '',
                'delete' => $this->bookmarkLoader->deleteView($namespace, $identifier),
                default => false,
            };
        } catch (InvalidArgumentException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        if (false === $changed) {
            return;
        }

        $viewModel = $gridRepository->getComponent()->getViewModel();
        if ($viewModel instanceof GridViewModel) {
            $viewModel->hydrateState();
        }
    }
}
