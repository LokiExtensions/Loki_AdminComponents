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
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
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

    #[
        DataFixture(CustomerFixture::class, ['email' => 'loki-first@example.com'], 'first'),
        DataFixture(CustomerFixture::class, ['email' => 'loki-second@example.com'], 'second'),
    ]
    public function testTwoCustomerSelectFieldsPreviewTheirOwnCustomer(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $firstId = (int)$fixtures->get('first')->getId();
        $secondId = (int)$fixtures->get('second')->getId();

        $first = $this->getEntitySelect(true, '', $firstId, 'customer_select');
        $second = $this->getEntitySelect(true, '', $secondId, 'customer_select');

        $this->assertSame('loki-first@example.com', $first->getCurrentItem()?->getData('email'));
        $this->assertSame('loki-second@example.com', $second->getCurrentItem()?->getData('email'));
        $this->assertStringContainsString('loki-first@example.com', $first->getJsData()['previewValue']);
        $this->assertStringContainsString('loki-second@example.com', $second->getJsData()['previewValue']);
        $this->assertSame('customer', $first->getJsData()['entityType']);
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

    private function getEntitySelect(
        bool $isAllowed,
        string $aclResource,
        int $value,
        string $fieldType = 'entity_select'
    ): EntitySelect {
        $objectManager = $this->getObjectManager();

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($isAllowed);
        $readAuthorization = new ReadAuthorization($authorization, $this->createStub(LoggerInterface::class));
        $objectManager->addSharedInstance($readAuthorization, ReadAuthorization::class);

        $fieldData = [
            'code' => 'admin_id',
            'field_type' => $fieldType,
        ];

        if ($fieldType === 'entity_select') {
            $fieldData['namespace'] = 'loki_admin_components_test_entity_select';
            $fieldData['provider'] = new SensitiveArrayProvider();
            $fieldData['acl_resource'] = $aclResource;
        }

        $field = $objectManager->get(FieldFactory::class)->create(null, $fieldData);
        $field->getFieldType();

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
