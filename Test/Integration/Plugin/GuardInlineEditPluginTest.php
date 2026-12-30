<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Plugin;

use Loki\AdminComponents\Plugin\GuardInlineEditPlugin;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Applies the guard to the real cms_page_listing, whose title and identifier columns have inline editor rules
 *
 * @magentoAppArea adminhtml
 */
class GuardInlineEditPluginTest extends AbstractBackendController
{
    public function testEmptyRequiredTitleIsRejected(): void
    {
        $proceeded = false;
        $result = $this->guard(['1' => ['title' => '', 'identifier' => 'foo']], $proceeded);

        $this->assertFalse($proceeded);
        $this->assertInstanceOf(Json::class, $result);
        $result->renderResult($this->getResponse());
        $this->assertSame(
            ['messages' => ['Title: This is a required field.'], 'error' => true],
            Bootstrap::getObjectManager()->get(\Magento\Framework\Serialize\Serializer\Json::class)
                ->unserialize((string)$this->getResponse()->getBody())
        );
    }

    public function testFilledRequiredTitleIsDispatched(): void
    {
        $proceeded = false;
        $this->guard(['1' => ['title' => 'Foo', 'identifier' => 'foo']], $proceeded);

        $this->assertTrue($proceeded);
    }

    private function guard(array $items, bool &$proceeded): mixed
    {
        $request = Bootstrap::getObjectManager()->create(HttpRequest::class);
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setParams([GuardInlineEditPlugin::NAMESPACE_PARAM => 'cms_page_listing', 'items' => $items]);

        $proceed = function () use (&$proceeded): ResultInterface {
            $proceeded = true;
            return Bootstrap::getObjectManager()->create(Json::class);
        };

        $plugin = Bootstrap::getObjectManager()->create(GuardInlineEditPlugin::class);

        return $plugin->aroundDispatch(Bootstrap::getObjectManager()->get(FrontController::class), $proceed, $request);
    }
}
