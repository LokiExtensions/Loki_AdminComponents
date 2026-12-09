<?php declare(strict_types=1);

namespace Loki\AdminComponents\Component\Form;

use Exception;
use Loki\AdminComponents\Acl\ActionAuthorization;
use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Exception\FormActionException;
use Loki\AdminComponents\Exception\NoProviderException;
use Loki\AdminComponents\Form\Item\ItemDeleteValidatorInterface;
use Loki\AdminComponents\Form\Item\ItemValidatorInterface;
use Loki\AdminComponents\Util\RedirectUrlValidator;
use Loki\Components\Exception\RedirectException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\AbstractBlock;
use RuntimeException;
use Throwable;
use Loki\AdminComponents\Form\Action\ActionListing;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerInterface;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerListing;
use Loki\AdminComponents\ProviderHandler\UiFormHandler;
use Loki\AdminComponents\UiComponent\UiFormProvider;
use Loki\Components\Component\ComponentRepository;

/**
 * @method FormViewModel getViewModel()
 * @method FormContext getContext()
 */
class FormRepository extends ComponentRepository
{
    public function __construct(
        private RequestInterface $request,
        private ProviderHandlerListing $providerHandlerListing,
        private ObjectManagerInterface $objectManager,
        private ActionListing $actionListing,
        private ActionAuthorization $actionAuthorization,
        private MessageManagerInterface $messageManager,
        private RedirectUrlValidator $redirectUrlValidator,
        private ReadAuthorization $readAuthorization,
    ) {
    }

    // @todo: Remove the need for this
    public function getValue(): mixed
    {
        return $this->getItem();
    }

    public function getItem(): ?DataObject
    {
        if (false === $this->readAuthorization->isAllowed($this->getBlock())) {
            return null;
        }

        $id = $this->getRequestedId();
        if ($id) {
            try {
                return $this->getProviderHandler()->getItem($this->getProvider(), $id);
            } catch (Throwable $e) {
                $this->getContext()->getMessageManager()->addErrorMessage($e->getMessage());
            }
        }

        if ($this->isUiForm()) {
            return $this->getProviderHandler()->createItem($this->getProvider(), null);
        }

        try {
            $item = $this->getFactory()->create();
        } catch (NoProviderException|RuntimeException $e) {
            return null;
        }

        $resourceModel = $this->getResourceModel();
        if ($resourceModel) {
            // @todo: Move this into separate class TableSchema (or use core)
            $tableColumns = $resourceModel->getConnection()->describeTable($resourceModel->getMainTable());
            foreach ($tableColumns as $tableColumn) {
                $item->setData(
                    $tableColumn['COLUMN_NAME'],
                    $this->getDefaultValueFromDataType($tableColumn['DATA_TYPE'])
                );
            }
        }

        return $item;
    }

    private function getRequestedId(): int
    {
        $idParam = (string)$this->getComponent()->getViewModel()->getBlock()->getIdParam();
        if (empty($idParam) && $this->isUiForm()) {
            $idParam = $this->getUiFormHandler()->getDefinition($this->getProvider())->getRequestFieldName();
        }

        if (empty($idParam)) {
            $idParam = 'id';
        }

        return (int)$this->request->getParam($idParam);
    }

    private function getDefaultValueFromDataType(string $dataType): mixed
    {
        if (in_array($dataType, ['int', 'tinyint'])) {
            return 0;
        }

        if (in_array($dataType, ['varchar', 'text', 'smalltext', 'mediumtext'])) {
            return '';
        }

        if (in_array($dataType, ['date'])) {
            return '0000-00-00';
        }

        return null;
    }

    // @todo: Rename saveValue to handleValue
    public function saveValue(mixed $value): void
    {
        if (!is_array($value) || !isset($value['actions']) || !is_array($value['actions'])) {
            return;
        }

        $actions = $this->actionListing->getActions();
        $actionSuccess = false;

        foreach ($value['actions'] as $actionName) {
            if (false === array_key_exists($actionName, $actions)) {
                continue;
            }

            if (false === $this->actionAuthorization->isAllowed($this->getBlock(), (string)$actionName)) {
                $this->messageManager->addErrorMessage(
                    __('You are not allowed to perform the action "%1".', $actionName)
                );
                return;
            }

            $action = $actions[$actionName];
            try {
                $action->execute($this, $value);
                $actionSuccess = true;
            } catch (FormActionException) {
                return;
            }
        }

        if (false === $actionSuccess) {
            return;
        }

        if (isset($value['redirect']) && $this->redirectUrlValidator->isValid($value['redirect'])) {
            throw (new RedirectException)->setUrl($value['redirect']);
        }
    }

    /**
     * @return ItemValidatorInterface[]
     */
    public function getItemValidators(): array
    {
        $itemValidatorsFromBlock = $this->getBlock()->getItemValidators();
        if (empty($itemValidatorsFromBlock)) {
            return [];
        }

        $itemValidators = [];
        foreach ($itemValidatorsFromBlock as $itemValidator) {
            if ($itemValidator instanceof ItemValidatorInterface) {
                $itemValidators[] = $itemValidator;
            }
        }

        return $itemValidators;
    }

    /**
     * @return ItemDeleteValidatorInterface[]
     */
    public function getItemDeleteValidators(): array
    {
        $itemDeleteValidatorsFromBlock = $this->getBlock()->getItemDeleteValidators();
        if (empty($itemDeleteValidatorsFromBlock) || !is_array($itemDeleteValidatorsFromBlock)) {
            return [];
        }

        return array_values(array_filter(
            $itemDeleteValidatorsFromBlock,
            fn ($itemDeleteValidator) => $itemDeleteValidator instanceof ItemDeleteValidatorInterface
        ));
    }

    public function getItemFromData(array $data): DataObject
    {
        if (!isset($data['item'][$this->getPrimaryKey()])) {
            return $this->getFactory()->create();
        }

        $id = (int)$data['item'][$this->getPrimaryKey()];
        $requestedId = $this->getRequestedId();
        if ($id !== $requestedId && ($requestedId > 0 || $id > 0)) {
            $this->messageManager->addErrorMessage(__('The submitted item does not match the item being edited.'));
            throw new FormActionException('Item ID mismatch');
        }

        if (!empty($id)) {
            return $this->getProviderHandler()->getItem($this->getProvider(), $id);
        }

        try {
            $factory = $this->getFactory();
        } catch (Exception $e) {
            $factory = null;
        }

        return $this->getProviderHandler()->createItem($this->getProvider(), $factory);
    }

    // @todo: Can this be private?
    public function getPrimaryKey(): string
    {
        if ($this->isUiForm()) {
            return $this->getUiFormHandler()->getPrimaryKey($this->getProvider());
        }

        $resourceModel = $this->getResourceModel();
        if ($resourceModel) {
            return $resourceModel->getIdFieldName();
        }

        return 'id';
    }

    public function getProvider(): object
    {
        $provider = $this->getBlock()->getProvider();
        if (is_object($provider)) {
            return $provider;
        }

        $uiComponent = (string)$this->getBlock()->getData('ui_component');
        if (empty($provider) && $uiComponent !== '') {
            $provider = $this->objectManager->create(UiFormProvider::class, [
                'namespace' => $uiComponent,
                'routeBase' => (string)$this->getBlock()->getData('ui_component_route'),
                'excludedFieldsets' => (array)$this->getBlock()->getData('ui_excluded_fieldsets'),
                'excludedFields' => (array)$this->getBlock()->getData('ui_excluded_fields'),
            ]);
            $this->getBlock()->setProvider($provider);
            return $provider;
        }

        if (empty($provider)) {
            throw new NoProviderException('No provider for block "'.$this->getBlock()->getNameInLayout().'"');
        }

        $provider = $this->objectManager->get($provider);

        if (is_object($provider)) {
            return $provider;
        }

        throw new NoProviderException('Empty grid provider for block "'.$this->getBlock()->getNameInLayout().'"');
    }

    private function getFactory(): object
    {
        $factoryClass = $this->getBlock()->getFactory();
        if (empty($factoryClass)) {
            $modelClass = $this->getProviderHandler()->getModelClass($this->getProvider());
            if (!empty($modelClass)) {
                $factoryClass = $modelClass . 'Factory';
            }
        }

        if (empty($factoryClass)) {
            throw new RuntimeException('No factory class set');
        }

        $factory = $this->objectManager->get($factoryClass);

        if (false === is_object($factory)) {
            throw new RuntimeException('Empty factory "'.$factoryClass.'"');
        }

        return $factory;
    }

    public function isUiForm(): bool
    {
        return (string)$this->getBlock()->getData('ui_component') !== '';
    }

    public function getUiFormHandler(): UiFormHandler
    {
        $providerHandler = $this->getProviderHandler();
        if (false === $providerHandler instanceof UiFormHandler) {
            throw new RuntimeException('The form "'.$this->getBlock()->getNameInLayout().'" is not a UI component form');
        }

        return $providerHandler;
    }

    private function getBlock(): AbstractBlock
    {
        return $this->getComponent()->getViewModel()->getBlock();
    }

    public function getProviderHandler(): ProviderHandlerInterface
    {
        $providerHandlerName = (string)$this->getBlock()->getProviderHandler();
        if (!empty($providerHandlerName)) {
            return $this->providerHandlerListing->getByName($providerHandlerName);
        }

        return $this->providerHandlerListing->getByProvider($this->getProvider());
    }

    public function getModel(): ?object
    {
        $modelClass = $this->getBlock()->getModelClass();
        if (empty($modelClass)) {
            return null;
        }

        return $this->objectManager->get($modelClass);
    }

    public function getResourceModel(): ?AbstractDb
    {
        try {
            $providerHandler = $this->getProviderHandler();
        } catch (NoProviderException $e) {
            return null;
        }

        $resourceModelClass = $this->getBlock()->getResourceModel();
        if (empty($resourceModelClass)) {
            $resourceModelClass = $providerHandler->getResourceModelClass($this->getProvider());
        }

        if (empty($resourceModelClass)) {
            return null;
        }

        $resourceModel = $this->objectManager->get($resourceModelClass);
        if (empty($resourceModel)) {
            throw new RuntimeException('Unable to instantiate resource model from class "'.$resourceModelClass.'"');
        }

        if (false === $resourceModel instanceof AbstractDb) {
            throw new RuntimeException(
                'Resource model "'.$resourceModelClass.'" is not an instance of '.AbstractDb::class
            );
        }

        return $resourceModel;
    }
}
