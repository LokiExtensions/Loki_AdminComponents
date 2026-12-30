<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration;

use Loki\AdminComponents\Form\Field\FieldsResolver;
use Loki\AdminComponents\Form\Field\FieldsResolver\ProviderFieldsResolver;
use Loki\AdminComponents\Form\Fieldset\FieldsetsResolver;
use Loki\AdminComponents\Form\Fieldset\FieldsetsResolver\ProviderFieldsetsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\AclButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\BlockButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\DefaultFormButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\DefaultGridButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\ProviderButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\UiComponentButtonsResolver;
use Loki\AdminComponents\Ui\Button\ButtonsResolver\UiFormButtonsResolver;
use Loki\AdminComponents\Form\Fieldset\FieldsetsResolver\UiComponentFieldsetsResolver;
use Loki\AdminComponents\Plugin\GuardInlineEditPlugin;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Interception\PluginListInterface;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[AppArea('adminhtml')]
class DiConfigurationTest extends TestCase
{
    public function testButtonsResolversAreConfiguredInOrder(): void
    {
        $buttonsResolver = ObjectManager::getInstance()->create(ButtonsResolver::class);
        $resolvers = $this->getPrivateProperty($buttonsResolver, 'buttonsResolvers');

        $this->assertSame(['provider', 'block', 'ui_component', 'ui_form', 'default_grid', 'default_form', 'acl'], array_keys($resolvers));
        $this->assertInstanceOf(ProviderButtonsResolver::class, $resolvers['provider']);
        $this->assertInstanceOf(BlockButtonsResolver::class, $resolvers['block']);
        $this->assertInstanceOf(UiComponentButtonsResolver::class, $resolvers['ui_component']);
        $this->assertInstanceOf(UiFormButtonsResolver::class, $resolvers['ui_form']);
        $this->assertInstanceOf(DefaultGridButtonsResolver::class, $resolvers['default_grid']);
        $this->assertInstanceOf(DefaultFormButtonsResolver::class, $resolvers['default_form']);
        $this->assertInstanceOf(AclButtonsResolver::class, $resolvers['acl']);
    }

    public function testFieldsetsResolversDoNotResolveProviderFieldsetsTwice(): void
    {
        $fieldsetsResolver = ObjectManager::getInstance()->create(FieldsetsResolver::class);
        $resolvers = $this->getPrivateProperty($fieldsetsResolver, 'fieldsetsResolvers');

        $this->assertSame(['provider', 'ui_component'], array_keys($resolvers));
        $this->assertInstanceOf(ProviderFieldsetsResolver::class, $resolvers['provider']);
        $this->assertInstanceOf(UiComponentFieldsetsResolver::class, $resolvers['ui_component']);

        $resolverClasses = array_map(fn (object $resolver) => get_class($resolver), $resolvers);
        $this->assertSame(array_unique($resolverClasses), $resolverClasses);
    }

    public function testFieldsResolversAreConfigured(): void
    {
        $fieldsResolver = ObjectManager::getInstance()->create(FieldsResolver::class);
        $resolvers = $this->getPrivateProperty($fieldsResolver, 'fieldsResolvers');

        $this->assertSame(['provider'], array_keys($resolvers));
        $this->assertInstanceOf(ProviderFieldsResolver::class, $resolvers['provider']);
    }

    public function testInlineEditGuardInterceptsTheFrontController(): void
    {
        $plugins = ObjectManager::getInstance()->get(PluginListInterface::class);
        $plugins->getNext(FrontController::class, 'dispatch');

        $this->assertInstanceOf(
            GuardInlineEditPlugin::class,
            $plugins->getPlugin(FrontController::class, 'Loki_AdminComponents::guardInlineEdit')
        );
    }

    private function getPrivateProperty(object $object, string $propertyName): array
    {
        $property = new ReflectionProperty($object, $propertyName);
        return $property->getValue($object);
    }
}
