<?php declare(strict_types=1);

namespace Loki\AdminComponents\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Ui\Button\ButtonFactory;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\Components\Component\ComponentRepository;

/**
 * Adds the toolbar buttons of a UI component listing (like "Add New Page") to a grid that has no buttons yet
 */
class UiComponentButtonsResolver implements ButtonsResolverInterface
{
    public function __construct(
        private readonly ButtonFactory $buttonFactory,
    ) {
    }

    public function resolve(ComponentRepository $repository, array $buttons = []): array
    {
        if (!empty($buttons) || false === $repository instanceof GridRepository) {
            return $buttons;
        }

        $viewModel = $repository->getViewModel();
        if (false === $viewModel instanceof GridViewModel) {
            return $buttons;
        }

        $definition = $viewModel->getUiDefinition();
        if (false === $definition instanceof ListingDefinition) {
            return $buttons;
        }

        $uiButtons = $definition->getButtons();
        uasort($uiButtons, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);
        foreach ($uiButtons as $name => $uiButton) {
            if ($uiButton['url'] === '') {
                continue;
            }

            $buttons[$name] = $this->buttonFactory->createLinkAction(
                $viewModel->rewriteUiUrl($uiButton['url']),
                $uiButton['label'],
                $uiButton['class'],
                primary: str_contains($uiButton['class'], 'primary'),
                id: $name,
            );
        }

        return $buttons;
    }
}
