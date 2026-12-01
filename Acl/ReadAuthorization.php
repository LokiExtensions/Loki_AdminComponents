<?php declare(strict_types=1);

namespace Loki\AdminComponents\Acl;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Psr\Log\LoggerInterface;

class ReadAuthorization
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isAllowed(AbstractBlock $block): bool
    {
        $aclResource = $block->getData('acl_resource');
        if (false === is_string($aclResource) || $aclResource === '') {
            $this->logger->warning(
                'Loki admin component "'.$block->getNameInLayout().'" has no "acl_resource" argument, '
                .'so its data is not loaded'
            );

            return false;
        }

        return $this->authorization->isAllowed($aclResource);
    }
}
