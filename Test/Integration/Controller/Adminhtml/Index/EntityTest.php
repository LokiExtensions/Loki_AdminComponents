<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @magentoAppArea adminhtml
 */
class EntityTest extends AbstractBackendController
{
    private const BASE_URI = 'backend/loki_admin_components/index/entity';

    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Loki_AdminComponents::entity';
        $this->uri = self::BASE_URI.'/entity_type/customer';
    }

    public static function getEntityTypes(): array
    {
        return [
            'customer' => ['customer', 'Magento_Customer::manage', 'Magento\Customer\Model\ResourceModel\Grid\Collection'],
            'order' => ['order', 'Magento_Sales::sales_order', 'Magento\Sales\Model\ResourceModel\Order\Grid\Collection'],
            'product' => ['product', 'Magento_Catalog::products', 'Magento\Catalog\Api\ProductRepositoryInterface'],
        ];
    }

    #[DataProvider('getEntityTypes')]
    public function testRendersEntitySelectGridForAllowedEntityType(
        string $entityType,
        string $aclResource,
        string $provider
    ): void {
        $this->dispatch(self::BASE_URI.'/entity_type/'.$entityType);

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $block = $this->getEntitySelectBlock();
        $this->assertInstanceOf(AbstractBlock::class, $block);
        $this->assertSame($aclResource, $block->getData('acl_resource'));
        $this->assertSame($provider, $block->getData('provider'));
        $this->assertSame('loki_admin_components_entity_'.$entityType, $block->getData('namespace'));
        $this->assertStringContainsString('function onSelectEntity(event)', (string)$response->getBody());
        $this->assertStringContainsString("entityType: '".$entityType."'", (string)$response->getBody());
    }

    public function testUnknownEntityTypeIsDenied(): void
    {
        $this->dispatch(self::BASE_URI.'/entity_type/admin_user');

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getEntitySelectBlock());
    }

    public function testMissingEntityTypeIsDenied(): void
    {
        $this->dispatch(self::BASE_URI);

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getEntitySelectBlock());
    }

    public function testEntityTypeWithoutPermissionIsDenied(): void
    {
        $this->_objectManager->get(AclBuilder::class)->getAcl()->deny($this->_auth->getUser()->getRoles(), 'Magento_Customer::manage');
        $this->dispatch($this->uri);

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getEntitySelectBlock());
    }

    public function testDoesNotRenderEntitySelectGridWithoutAdminLogin(): void
    {
        $this->_auth->logout();
        $this->dispatch($this->uri);

        $this->assertFalse($this->getEntitySelectBlock(), 'Anonymous visitors get the entity select grid');
    }

    private function getEntitySelectBlock(): BlockInterface|false
    {
        return $this->_objectManager->get(LayoutInterface::class)->getBlock('loki_admin_components.entity_select');
    }
}
