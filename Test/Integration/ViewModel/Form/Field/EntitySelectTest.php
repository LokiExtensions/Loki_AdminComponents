<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\ViewModel\Form\Field;

use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Test\Integration\Stub\SensitiveArrayProvider;
use Loki\AdminComponents\ViewModel\Form\Field\EntitySelect;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AppArea('adminhtml')]
class EntitySelectTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->getObjectManager()->removeSharedInstance(ReadAuthorization::class);
    }

    public function testPreviewShowsSelectedItem(): void
    {
        $entitySelect = $this->getEntitySelect(true, 'Magento_Backend::admin', 2);

        $this->assertSame('editor', $entitySelect->getCurrentItem()?->getData('username'));
    }

    public function testNoPreviewWithoutPermission(): void
    {
        $entitySelect = $this->getEntitySelect(false, 'Magento_Backend::admin', 2);

        $this->assertNull($entitySelect->getCurrentItem());
        $this->assertSame([], $entitySelect->getColumns());
    }

    public function testNoPreviewWithoutAclResource(): void
    {
        $entitySelect = $this->getEntitySelect(true, '', 2);

        $this->assertNull($entitySelect->getCurrentItem());
    }

    private function getEntitySelect(bool $isAllowed, string $aclResource, int $value): EntitySelect
    {
        $objectManager = $this->getObjectManager();

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($isAllowed);
        $readAuthorization = new ReadAuthorization($authorization, $this->createStub(LoggerInterface::class));
        $objectManager->addSharedInstance($readAuthorization, ReadAuthorization::class);

        $field = $objectManager->get(FieldFactory::class)->create(null, [
            'code' => 'admin_id',
            'field_type' => 'entity_select',
            'namespace' => 'loki_admin_components_test_entity_select',
            'provider' => new SensitiveArrayProvider(),
            'acl_resource' => $aclResource,
        ]);

        $formViewModel = $this->createStub(FormViewModel::class);
        $formViewModel->method('getItemValue')->willReturnMap([['admin_id', $value]]);

        $layout = $objectManager->get(LayoutInterface::class);
        $fieldBlock = $layout->createBlock(Template::class);
        $fieldBlock->setData('ancestor_view_model', $formViewModel);

        $block = $layout->createBlock(Template::class);
        $block->setData(['field' => $field, 'ancestor_block' => $fieldBlock]);

        return $objectManager->create(EntitySelect::class, [
            'block' => $block,
            'readAuthorization' => $readAuthorization,
        ]);
    }

    private function getObjectManager(): ObjectManager
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager;
    }
}
