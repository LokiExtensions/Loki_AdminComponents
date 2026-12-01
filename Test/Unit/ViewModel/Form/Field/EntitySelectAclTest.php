<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ViewModel\Form\Field;

use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\ViewModel\Form\Field\EntitySelect;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class EntitySelectAclTest extends TestCase
{
    public function testNoColumnsOrPreviewWithoutPermission(): void
    {
        $readAuthorization = $this->createMock(ReadAuthorization::class);
        $readAuthorization->expects($this->atLeastOnce())
            ->method('isAllowed')
            ->with($this->callback(fn (AbstractBlock $block) => $block->getData('acl_resource') === 'Magento_Customer::manage'))
            ->willReturn(false);

        $formViewModel = $this->createStub(FormViewModel::class);
        $formViewModel->method('getItemValue')->willReturn('42');

        $entitySelect = new EntitySelect($this->getFieldBlock($formViewModel), $readAuthorization);

        $this->assertSame([], $entitySelect->getColumns());
        $this->assertNull($entitySelect->getCurrentItem());
    }

    public function testNoPreviewWithoutValue(): void
    {
        $readAuthorization = $this->createMock(ReadAuthorization::class);
        $readAuthorization->expects($this->never())->method('isAllowed');

        $formViewModel = $this->createMock(FormViewModel::class);
        $formViewModel->expects($this->once())->method('getItemValue')->with('customer_id')->willReturn(null);

        $entitySelect = new EntitySelect($this->getFieldBlock($formViewModel), $readAuthorization);

        $this->assertNull($entitySelect->getCurrentItem());
    }

    private function getFieldBlock(FormViewModel $formViewModel): Template
    {
        $field = new Field(null, [
            'code' => 'customer_id',
            'scope' => 'item',
            'namespace' => 'customer_listing',
            'acl_resource' => 'Magento_Customer::manage',
        ]);

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturnCallback(
            fn () => $this->createPartialMock(Template::class, [])
        );

        $fieldBlock = $this->createPartialMock(Template::class, []);
        $fieldBlock->setData('ancestor_view_model', $formViewModel);

        $block = $this->createPartialMock(Template::class, ['getLayout']);
        $block->method('getLayout')->willReturn($layout);
        $block->setData(['field' => $field, 'ancestor_block' => $fieldBlock]);

        return $block;
    }
}
