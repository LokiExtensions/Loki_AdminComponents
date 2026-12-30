<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Traits;

use Loki\AdminComponents\UiComponent\FormDefinitionReader;
use Loki\AdminComponents\UiComponent\OptionsNormalizer;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;

trait ReadValueMap
{
    private function readValueMap(array $valueMap): array
    {
        return $this->readFieldMetadata(['formElement' => 'checkbox', 'valueMap' => $valueMap])['value_map'];
    }

    private function readFieldMetadata(array $config): array
    {
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('toggle');
        $field->method('getData')->willReturn($config);
        $provider = $this->createStub(DataProviderInterface::class);
        $provider->method('getConfigData')->willReturn(['submit_url' => '/save']);
        $context = $this->createStub(ContextInterface::class);
        $context->method('getDataProvider')->willReturn($provider);
        $form = $this->createStub(UiComponentInterface::class);
        $form->method('getContext')->willReturn($context);
        $form->method('getChildComponents')->willReturn([$field]);
        $reader = new FormDefinitionReader(
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(OptionsNormalizer::class),
            $this->createStub(AuthorizationInterface::class)
        );

        return $reader->read($form)->getFields()['toggle'];
    }
}
