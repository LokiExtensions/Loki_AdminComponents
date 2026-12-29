<?php

declare(strict_types=1);

namespace Loki\AdminComponents\ViewModel\Form\Field;

use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Form\Element\Textarea;
use Magento\Ui\Component\Form\Element\Wysiwyg;

class NativeEditor implements ArgumentInterface
{
    public function __construct(
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly ContextFactory $contextFactory,
        private readonly Manager $moduleManager
    ) {
    }

    public function getConfig(string $name): array
    {
        $isWysiwyg = $this->moduleManager->isEnabled('Magento_Cms')
            && $this->moduleManager->isEnabled('Magento_Widget')
            && $this->moduleManager->isEnabled('Magento_Variable');
        $editorConfig = $isWysiwyg ? ['wysiwyg' => true] : [];
        $component = $this->uiComponentFactory->create(
            $name,
            $isWysiwyg ? Wysiwyg::NAME : Textarea::NAME,
            [
                'context' => $this->contextFactory->create(['namespace' => $name]),
                'config' => $editorConfig,
                'data' => ['config' => $editorConfig],
            ]
        );
        $component->prepare();
        $config = array_replace_recursive(
            $component->getJsConfig($component),
            $component->getConfiguration(),
            ['name' => $name]
        );
        unset($config['extends']);

        return $config;
    }
}
