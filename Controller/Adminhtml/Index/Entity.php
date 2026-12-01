<?php declare(strict_types=1);

namespace Loki\AdminComponents\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory as ResultPageFactory;

class Entity extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_AdminComponents::entity';

    public const LAYOUT_HANDLE = 'loki_admin_components_entity';

    /**
     * @param array<string, string> $entityTypes Entity type code mapped to its ACL resource
     */
    public function __construct(
        Context $context,
        private ResultPageFactory $resultPageFactory,
        private array $entityTypes = [],
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $entityType = $this->getRequest()->getParam('entity_type');
        if (false === is_string($entityType) || false === $this->isAllowedEntityType($entityType)) {
            /** @var Raw $result */
            $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
            $result->setHttpResponseCode(403);
            $result->setContents((string)__('You are not allowed to select this type of entity.'));

            return $result;
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->getLayout()->getUpdate()->addHandle(self::LAYOUT_HANDLE);
        $resultPage->getLayout()->getUpdate()->addHandle(self::LAYOUT_HANDLE.'_'.$entityType);

        return $resultPage;
    }

    private function isAllowedEntityType(string $entityType): bool
    {
        $aclResource = $this->entityTypes[$entityType] ?? null;
        if (false === is_string($aclResource) || $aclResource === '') {
            return false;
        }

        return $this->_authorization->isAllowed($aclResource);
    }
}
