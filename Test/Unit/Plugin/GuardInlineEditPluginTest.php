<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Plugin;

use Loki\AdminComponents\Plugin\GuardInlineEditPlugin;
use Loki\AdminComponents\UiComponent\EditorValidator;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use PHPUnit\Framework\TestCase;

class GuardInlineEditPluginTest extends TestCase
{
    private const NAMESPACE_PARAM = 'loki_inline_edit_namespace';

    public function testEmptyRequiredValueIsRejectedWithoutDispatching(): void
    {
        $json = $this->createMock(Json::class);
        $json->expects($this->once())->method('setData')->with([
            'messages' => ['Request Path: This is a required field.'],
            'error' => true,
        ])->willReturnSelf();

        $result = $this->dispatch(
            ['items' => ['5' => ['request_path' => '', 'redirect_type' => '301']]],
            expectProceed: false,
            json: $json
        );

        $this->assertSame($json, $result);
    }

    public function testWhitespaceOnlyRequiredValueIsRejected(): void
    {
        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnSelf();

        $this->assertSame($json, $this->dispatch(['items' => ['5' => ['request_path' => '  ']]], false, json: $json));
    }

    public function testEveryItemIsChecked(): void
    {
        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnSelf();

        $result = $this->dispatch(
            ['items' => ['5' => ['request_path' => 'a'], '6' => ['request_path' => '']]],
            false,
            json: $json
        );

        $this->assertSame($json, $result);
    }

    public function testValidValueIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(['items' => ['5' => ['request_path' => 'foo']]]));
    }

    public function testColumnsWithoutRulesMayBeEmpty(): void
    {
        $this->assertSame('proceeded', $this->dispatch(
            ['items' => ['5' => ['request_path' => 'foo', 'description' => '', 'unknown' => '']]]
        ));
    }

    public function testRequestWithoutNamespaceIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(
            ['items' => ['5' => ['request_path' => '']]],
            namespace: ''
        ));
    }

    public function testRequestWithoutItemsIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(['items' => 'foo']));
        $this->assertSame('proceeded', $this->dispatch([]));
        $this->assertSame('proceeded', $this->dispatch(['items' => ['5' => 'foo']]));
    }

    public function testGetRequestIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(
            ['items' => ['5' => ['request_path' => '']]],
            isPost: false
        ));
    }

    public function testRequestWithoutAdminSessionIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(
            ['items' => ['5' => ['request_path' => '']]],
            isLoggedIn: false
        ));
    }

    public function testUnloadableListingIsDispatched(): void
    {
        $this->assertSame('proceeded', $this->dispatch(
            ['items' => ['5' => ['request_path' => '']]],
            throwOnLoad: true
        ));
    }

    private function dispatch(
        array $params,
        bool $expectProceed = true,
        string $namespace = 'url_rewrite_listing',
        bool $isPost = true,
        bool $isLoggedIn = true,
        bool $throwOnLoad = false,
        ?Json $json = null
    ): mixed {
        $request = $this->createMock(HttpRequest::class);
        $request->method('isPost')->willReturn($isPost);
        $request->method('getParam')->willReturnCallback(
            fn (string $name) => $name === self::NAMESPACE_PARAM ? $namespace : ($params[$name] ?? null)
        );

        $provider = $this->createMock(ListingDefinitionProvider::class);
        if ($throwOnLoad) {
            $provider->method('get')->willThrowException(new \RuntimeException('Unknown listing'));
        } else {
            $provider->method('get')->with('url_rewrite_listing')->willReturn(new ListingDefinition(
                'url_rewrite_listing',
                'url_rewrite_id',
                columns: [
                    'request_path' => [
                        'code' => 'request_path',
                        'label' => 'Request Path',
                        'editor' => ['editorType' => 'text', 'validation' => ['required-entry' => true]],
                    ],
                    'redirect_type' => ['code' => 'redirect_type', 'editor' => ['editorType' => 'select']],
                    'description' => ['code' => 'description', 'editor' => ['editorType' => 'text']],
                ]
            ));
        }

        $session = $this->createMock(Session::class);
        $session->method('isLoggedIn')->willReturn($isLoggedIn);

        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json ?? $this->createStub(Json::class));

        $proceeded = false;
        $proceed = function () use (&$proceeded): ResultInterface {
            $proceeded = true;
            return new class implements ResultInterface {
                public function setHttpResponseCode($httpCode) { return $this; }
                public function setHeader($name, $value, $overwrite = false) { return $this; }
                public function renderResult(\Magento\Framework\App\ResponseInterface $response) { return $this; }
            };
        };

        $plugin = new GuardInlineEditPlugin($provider, new EditorValidator(), $jsonFactory, $session);
        $result = $plugin->aroundDispatch($this->createStub(FrontController::class), $proceed, $request);

        $this->assertSame($expectProceed, $proceeded);

        return $proceeded ? 'proceeded' : $result;
    }
}
