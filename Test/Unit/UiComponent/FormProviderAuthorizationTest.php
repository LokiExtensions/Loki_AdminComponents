<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\FormDefinitionProvider;
use Loki\AdminComponents\UiComponent\FormDefinitionReader;
use Loki\AdminComponents\UiComponent\ListingLoader;
use Loki\AdminComponents\UiComponent\OptionsNormalizer;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\TestCase;

final class FormProviderAuthorizationTest extends TestCase
{
    private const RESOURCE = 'Example_Module::view';

    public function testDeniedProviderIsNotReadForSubmitUrlFallback(): void
    {
        $dataProvider = $this->createMock(DataProviderInterface::class);
        $dataProvider->expects($this->never())->method('getData');
        $provider = $this->createProvider($dataProvider, false);

        $this->expectException(AuthorizationException::class);
        $provider->get('example_form');
    }

    public function testDeniedProviderIsNotReadForFormItem(): void
    {
        $dataProvider = $this->createMock(DataProviderInterface::class);
        $dataProvider->expects($this->never())->method('getData');
        $provider = $this->createProvider($dataProvider, false);

        $this->expectException(AuthorizationException::class);
        $provider->getData('example_form', 1, '');
    }

    public function testAllowedProviderReturnsFormItemData(): void
    {
        $dataProvider = $this->createMock(DataProviderInterface::class);
        $dataProvider->expects($this->once())->method('getData')->willReturn([1 => ['name' => 'Example']]);
        $provider = $this->createProvider($dataProvider, true);

        self::assertSame(['name' => 'Example'], $provider->getData('example_form', 1, ''));
    }

    private function createProvider(DataProviderInterface $dataProvider, bool $allowed): FormDefinitionProvider
    {
        $dataProvider->method('getConfigData')->willReturn(['aclResource' => self::RESOURCE]);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([[self::RESOURCE, null, $allowed]]);

        $context = $this->createStub(ContextInterface::class);
        $context->method('getDataProvider')->willReturn($dataProvider);
        $form = $this->createStub(UiComponentInterface::class);
        $form->method('getContext')->willReturn($context);
        $form->method('getChildComponents')->willReturn([]);

        $loader = $this->createStub(ListingLoader::class);
        $loader->method('load')->willReturn($form);
        $loader->method('runInRoute')->willReturnCallback(static fn (string $route, callable $callback) => $callback());
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParams')->willReturn([]);

        return new FormDefinitionProvider(
            $loader,
            new FormDefinitionReader(
                $this->createStub(ObjectManagerInterface::class),
                $this->createStub(OptionsNormalizer::class),
                $authorization
            ),
            $request
        );
    }
}
