<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Form\Field;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Form\Field\FieldsResolver;
use Magento\Framework\App\ObjectManager;
use Magento\Store\Model\ResourceModel\Website;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class RequiredFieldDefinitionTest extends TestCase
{
    public function testRequiredFlagFromLayoutFieldDefinitionIsApplied(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->method('getResourceModel')->willReturn(ObjectManager::getInstance()->get(Website::class));
        $repository->method('getPrimaryKey')->willReturn('website_id');

        $fields = ObjectManager::getInstance()->create(FieldsResolver::class)->resolve($repository, [
            'name' => ['required' => true],
        ]);

        $this->assertTrue($fields['name']->isRequired());
        $this->assertArrayHasKey('required', $fields['name']->getFieldAttributes());
        $this->assertFalse($fields['code']->isRequired());
        $this->assertArrayNotHasKey('required', $fields['code']->getFieldAttributes());
    }
}
