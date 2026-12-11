<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\Action;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Grid\StateManager;

class RemoveFilterAction implements ActionInterface
{
    public function __construct(
        private StateManager $stateManager,
    ) {
    }

    public function execute(GridRepository $gridRepository, array $value): void
    {
        if (!isset($value['removeFilter']) || !is_string($value['removeFilter'])) {
            return;
        }

        $this->stateManager->get($gridRepository->getNamespace())->removeFilter($value['removeFilter']);
    }
}
