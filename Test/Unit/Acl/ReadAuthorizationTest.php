<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Acl;

use Loki\AdminComponents\Acl\ReadAuthorization;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ReadAuthorizationTest extends TestCase
{
    public function testMissingAclResourceIsDeniedAndLogged(): void
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects($this->never())->method('isAllowed');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $this->assertFalse((new ReadAuthorization($authorization, $logger))->isAllowed($this->getBlock()));
    }

    public function testConfiguredAclResourceIsChecked(): void
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects($this->exactly(2))
            ->method('isAllowed')
            ->with('Vendor_Module::view')
            ->willReturnOnConsecutiveCalls(true, false);

        $readAuthorization = new ReadAuthorization($authorization, $this->createStub(LoggerInterface::class));
        $block = $this->getBlock(['acl_resource' => 'Vendor_Module::view']);

        $this->assertTrue($readAuthorization->isAllowed($block));
        $this->assertFalse($readAuthorization->isAllowed($block));
    }

    private function getBlock(array $data = []): Template
    {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData($data);

        return $block;
    }
}
