<?php declare(strict_types=1);

namespace Loki\AdminComponents\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\Ui\Button\Button;
use Loki\AdminComponents\Ui\Button\ButtonFactory;
use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Loki\Components\Component\ComponentRepository;

/**
 * Turns the buttons of a UI component form (save with options, delete, back, reset) into Loki buttons that
 * behave like the core buttons: saving and deleting post to the core controllers
 */
class UiFormButtonsResolver implements ButtonsResolverInterface
{
    public function __construct(
        private readonly ButtonFactory $buttonFactory,
        private readonly UiUrlRewriter $uiUrlRewriter,
    ) {
    }

    public function resolve(ComponentRepository $repository, array $buttons = []): array
    {
        if (!empty($buttons) || false === $repository instanceof FormRepository || false === $repository->isUiForm()) {
            return $buttons;
        }

        $providerHandler = $repository->getProviderHandler();
        if (false === $providerHandler instanceof UiFormHandler) {
            return $buttons;
        }

        $definition = $providerHandler->getDefinition($repository->getProvider());
        foreach ($definition->getButtons() as $name => $uiButton) {
            $button = $this->createButton($uiButton);
            if ($button instanceof Button) {
                $buttons[$name] = $button;
            }
        }

        return $buttons;
    }

    private function createButton(array $uiButton): ?Button
    {
        $subButtons = [];
        foreach ($uiButton['options'] as $option) {
            $subButton = $this->createButton($option);
            if ($subButton instanceof Button) {
                $subButtons[] = $subButton;
            }
        }

        $cssClass = $uiButton['class'];
        $primary = str_contains($cssClass, 'primary');
        $name = $uiButton['name'];

        foreach ($uiButton['actions'] as $action) {
            if ($action['action'] !== 'save') {
                continue;
            }

            return $this->buttonFactory->create(
                $name,
                'uiSaveAction',
                $uiButton['label'],
                $cssClass,
                subButtons: $subButtons,
                primary: $primary,
                attributes: [
                    'redirect' => $action['redirect'] ? '1' : '0',
                    'params' => (string)json_encode((object)$action['data']),
                ],
            );
        }

        $onClick = $uiButton['on_click'];
        if (preg_match('/deleteConfirm\(\s*\'((?:\\\\\'|[^\'])*)\'\s*,\s*\'([^\']+)\'/', $onClick, $match)) {
            return $this->buttonFactory->create(
                $name,
                'uiPostAction',
                $uiButton['label'],
                $cssClass,
                $match[2],
                $subButtons,
                $primary,
                ['confirm' => html_entity_decode(stripslashes($match[1]), ENT_QUOTES)],
            );
        }

        $url = $uiButton['url'];
        if (preg_match('/(?:location\.href\s*=|setLocation\()\s*\'([^\']+)\'/', $onClick, $match)) {
            $url = $match[1];
        }

        if ($url !== '') {
            return $this->buttonFactory->createLinkAction(
                $this->uiUrlRewriter->rewriteUrl($url),
                $uiButton['label'],
                $cssClass,
                $subButtons,
                $primary,
                $name,
            );
        }

        if ($name === 'reset') {
            return $this->buttonFactory->create($name, 'uiResetAction', $uiButton['label'], $cssClass);
        }

        return null;
    }
}
