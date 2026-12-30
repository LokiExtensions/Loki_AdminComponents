<?php declare(strict_types=1);

namespace Loki\AdminComponents\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Ui\Button\Button;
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
        foreach ((array)$viewModel->getBlock()->getData('ui_buttons') as $name => $uiButton) {
            if (false === is_array($uiButton) || empty($uiButton['label']) || empty($uiButton['url'])) {
                continue;
            }

            $uiButtons[(string)$name] = [
                'label' => (string)__($uiButton['label']),
                'url' => $viewModel->getUiButtonUrl((string)$uiButton['url'], (array)($uiButton['params'] ?? [])),
                'class' => (string)($uiButton['class'] ?? ''),
                'sort_order' => (int)($uiButton['sort_order'] ?? 0),
                'options' => $this->resolveOptions($viewModel, (array)($uiButton['options'] ?? [])),
            ];
        }

        uasort($uiButtons, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);
        foreach ($uiButtons as $name => $uiButton) {
            if ($uiButton['url'] === '') {
                continue;
            }

            $buttons[$name] = $this->buttonFactory->createLinkAction(
                $viewModel->rewriteUiUrl($uiButton['url']),
                $uiButton['label'],
                $uiButton['class'],
                $uiButton['options'] ?? [],
                primary: str_contains($uiButton['class'], 'primary'),
                id: $name,
            );
        }

        return $buttons;
    }

    /**
     * @return Button[] Sub buttons of a split button
     */
    private function resolveOptions(GridViewModel $viewModel, array $options): array
    {
        $subButtons = [];
        foreach ($options as $name => $option) {
            if (false === is_array($option) || empty($option['label']) || empty($option['url'])) {
                continue;
            }

            $subButtons[] = $this->buttonFactory->createLinkAction(
                $viewModel->rewriteUiUrl(
                    $viewModel->getUiButtonUrl((string)$option['url'], (array)($option['params'] ?? []))
                ),
                (string)__($option['label']),
                id: (string)$name,
            );
        }

        return $subButtons;
    }
}
