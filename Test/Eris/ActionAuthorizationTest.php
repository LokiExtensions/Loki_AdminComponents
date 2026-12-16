<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\Acl\ActionAuthorization;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

final class ActionAuthorizationTest extends TestCase
{
    use TestTrait;

    public function testGrantedViewingResourceDoesNotReplaceMissingOrMalformedWriteResources(): void
    {
        $this->forAll(Generators::nat())->then(function (int $suffix): void {
            $viewResource = 'Vendor_Module::view_' . $suffix;
            $authorization = $this->createStub(AuthorizationInterface::class);
            $authorization->method('isAllowed')->willReturnCallback(
                static fn (string $resource): bool => $resource === $viewResource
            );
            $actions = new ActionAuthorization($authorization);
            $block = $this->createPartialMock(Template::class, []);

            foreach ([null, '', $suffix, [$viewResource]] as $invalidResource) {
                $block->setData([
                    'acl_resource' => $viewResource,
                    'save_acl_resource' => $invalidResource,
                    'delete_acl_resource' => $invalidResource,
                ]);
                foreach (['save', 'duplicate', 'inline_edit', 'delete'] as $action) {
                    self::assertFalse($actions->isAllowed($block, $action), $action);
                }
            }
        });
    }
}
