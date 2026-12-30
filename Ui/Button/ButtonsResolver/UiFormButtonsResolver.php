<?php declare(strict_types=1);

namespace Loki\AdminComponents\Ui\Button\ButtonsResolver;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\Ui\Button\Button;
use Loki\AdminComponents\Ui\Button\ButtonFactory;
use Loki\AdminComponents\UiComponent\ParamResolver;
use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Loki\Components\Component\ComponentRepository;
use Magento\Backend\Model\UrlInterface;

/**
 * Turns the buttons of a UI component form (save with options, delete, back, reset) into Loki buttons that
 * behave like the core buttons: saving and deleting post to the core controllers
 */
class UiFormButtonsResolver implements ButtonsResolverInterface
{
    public function __construct(
        private readonly ButtonFactory $buttonFactory,
        private readonly UiUrlRewriter $uiUrlRewriter,
        private readonly ParamResolver $paramResolver,
        private readonly UrlInterface $urlBuilder,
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
            $button = $this->createButton($uiButton, $definition->getDeleteConfirmationMessage());
            if ($button instanceof Button) {
                $buttons[$name] = $button;
            }
        }

        foreach ((array)$repository->getViewModel()->getBlock()->getData('ui_buttons') as $name => $uiButton) {
            if (false === is_array($uiButton) || empty($uiButton['label']) || empty($uiButton['url'])) {
                continue;
            }

            $cssClass = (string)($uiButton['class'] ?? '');
            $buttons[(string)$name] = $this->buttonFactory->createLinkAction(
                $this->urlBuilder->getUrl(
                    (string)$uiButton['url'],
                    $this->paramResolver->resolve((array)($uiButton['params'] ?? []))
                ),
                (string)__($uiButton['label']),
                $cssClass,
                primary: str_contains($cssClass, 'primary'),
                id: (string)$name,
            );
        }

        return $buttons;
    }

    private function createButton(array $uiButton, string $deleteConfirmation = ''): ?Button
    {
        $subButtons = [];
        foreach ($uiButton['options'] as $option) {
            $subButton = $this->createButton($option, $deleteConfirmation);
            if ($subButton instanceof Button) {
                $subButtons[] = $subButton;
            }
        }

        $cssClass = $uiButton['class'];
        $primary = str_contains($cssClass, 'primary');
        $name = $uiButton['name'];

        foreach ($uiButton['actions'] as $action) {
            $actionUrl = (string)($action['url'] ?? '');
            if ($actionUrl !== '' && str_contains(strtolower($action['action']), 'delete')) {
                return $this->buttonFactory->create(
                    $name,
                    'uiPostAction',
                    $uiButton['label'],
                    $cssClass,
                    $actionUrl,
                    $subButtons,
                    $primary,
                    ['confirm' => $deleteConfirmation !== '' ? $deleteConfirmation : (string)__('Are you sure you want to do this?')],
                );
            }

            if ($action['action'] === 'closeModal') {
                return $this->buttonFactory->create($name, 'closeAction', $uiButton['label'], $cssClass);
            }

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
        $deleteConfirm = '/deleteConfirm\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1\s*,\s*([\'"])([^\'"]+)\3\s*(,)?/';
        if (preg_match($deleteConfirm, $onClick, $match)) {
            $hasPostData = isset($match[5]);

            return $this->buttonFactory->create(
                $name,
                $hasPostData ? 'uiPostAction' : 'redirectAction',
                $uiButton['label'],
                $cssClass,
                $match[4],
                $subButtons,
                $primary,
                ['confirm' => html_entity_decode($this->decodeJsString($match[2]), ENT_QUOTES)],
            );
        }

        $url = $uiButton['url'];
        if ($onClick === '' && $url !== '' && ($name === 'delete' || str_contains($cssClass, 'delete'))) {
            return $this->buttonFactory->create(
                $name,
                'uiPostAction',
                $uiButton['label'],
                $cssClass,
                $url,
                $subButtons,
                $primary,
                ['confirm' => (string)__('Are you sure you want to do this?')],
            );
        }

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

    private function decodeJsString(string $value): string
    {
        $escapeSequence = '/\\\\u(d[89ab][0-9a-f]{2})\\\\u(d[c-f][0-9a-f]{2})'
            .'|\\\\u([0-9a-f]{4})|\\\\x([0-9a-f]{2})|\\\\(.)/is';

        return (string)preg_replace_callback(
            $escapeSequence,
            static function (array $match): string {
                if ($match[1] !== null) {
                    $codePoint = 0x10000 + ((hexdec($match[1]) - 0xD800) << 10) + (hexdec($match[2]) - 0xDC00);

                    return (string)mb_chr($codePoint, 'UTF-8');
                }

                $hex = $match[3] ?? $match[4];

                return $hex === null ? (string)$match[5] : (string)mb_chr((int)hexdec($hex), 'UTF-8');
            },
            $value,
            flags: PREG_UNMATCHED_AS_NULL
        );
    }
}
