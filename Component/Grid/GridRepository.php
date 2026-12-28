<?php declare(strict_types=1);

namespace Loki\AdminComponents\Component\Grid;

use Loki\AdminComponents\Acl\ActionAuthorization;
use Loki\AdminComponents\Acl\ReadAuthorization;
use Magento\Framework\DataObject;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Loki\AdminComponents\Exception\NoProviderException;
use Loki\AdminComponents\Grid\Action\ActionListing;
use Loki\AdminComponents\Grid\Filter\StaticFilterMatcher;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\StateManager;
use Loki\AdminComponents\ProviderHandler\ArrayHandler;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerInterface;
use Loki\AdminComponents\ProviderHandler\RepositoryHandler;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Loki\AdminComponents\UiComponent\ParamResolver;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Loki\AdminComponents\ProviderHandler\ProviderHandlerListing;
use Loki\Components\Component\ComponentRepository;

/**
 * @method GridViewModel getViewModel()
 */
class GridRepository extends ComponentRepository
{
    public function __construct(
        private StateManager $stateManager,
        private ProviderHandlerListing $providerHandlerListing,
        private ObjectManagerInterface $objectManager,
        private ActionListing $actionListing,
        private ActionAuthorization $actionAuthorization,
        private MessageManagerInterface $messageManager,
        private ReadAuthorization $readAuthorization,
        private StaticFilterMatcher $staticFilterMatcher,
    ) {
    }

    public function getNamespace(): string
    {
        return $this->getViewModel()->getNamespace();
    }

    // @todo: Remove the requirement for this
    public function getValue(): mixed
    {
        return $this->getItems();
    }

    public function getPrimaryKey(): string
    {
        $providerHandler = $this->getProviderHandler();
        if ($providerHandler instanceof UiComponentHandler) {
            return $providerHandler->getPrimaryKey($this->getProvider());
        }

        if ($this->getResourceModel()) {
            return $this->getResourceModel()->getIdFieldName();
        }

        // @todo: Make this configurable

        return 'id';
    }

    public function getItems(): array
    {
        if (false === $this->readAuthorization->isAllowed($this->getBlock())) {
            return [];
        }

        $searchableFields = $this->getViewModel()->getSearchableFields();
        $this->getState()->setSearchableFields($searchableFields);

        return $this->getProviderHandler()->getItems($this->getProvider(), $this->getState());
    }

    public function getItem(int|string $identifier): ?DataObject
    {
        if (false === $this->readAuthorization->isAllowed($this->getBlock())) {
            return null;
        }

        $providerHandler = $this->getProviderHandler();
        $item = $providerHandler->getItem($this->getItemProvider(), $identifier);
        $matchMode = $this->getMatchMode($providerHandler);
        if (false === $this->staticFilterMatcher->matches($item, $this->getBlock(), $matchMode)) {
            return null;
        }

        return $item;
    }

    private function getItemProvider(): object
    {
        $provider = $this->getBlock()->getProvider();
        if (is_string($provider) && $provider !== '') {
            return $this->objectManager->create($provider);
        }

        if ($provider instanceof UiComponentProvider) {
            return $provider;
        }

        return $this->getProvider();
    }

    private function getMatchMode(ProviderHandlerInterface $providerHandler): string
    {
        return match (true) {
            $providerHandler instanceof ArrayHandler => StaticFilterMatcher::MODE_ARRAY,
            $providerHandler instanceof RepositoryHandler => StaticFilterMatcher::MODE_REPOSITORY,
            default => StaticFilterMatcher::MODE_SQL,
        };
    }

    public function getProviderHandler(): ProviderHandlerInterface
    {
        $providerHandlerName = (string)$this->getBlock()->getProviderHandler();
        if (!empty($providerHandlerName)) {
            return $this->providerHandlerListing->getByName($providerHandlerName);
        }

        $provider = $this->getProvider();
        return $this->providerHandlerListing->getByProvider($provider);
    }

    public function getProvider()
    {
        $provider = $this->getBlock()->getProvider();
        if (is_object($provider)) {
            return $provider;
        }

        $uiComponent = (string)$this->getBlock()->getData('ui_component');
        if (empty($provider) && $uiComponent !== '') {
            $provider = $this->objectManager->create(UiComponentProvider::class, [
                'namespace' => $uiComponent,
                'routeBase' => (string)$this->getBlock()->getData('ui_component_route'),
                'params' => $this->objectManager->get(ParamResolver::class)->resolve(
                    (array)$this->getBlock()->getData('ui_component_params')
                ),
            ]);
            $this->getBlock()->setProvider($provider);
            return $provider;
        }

        if (empty($provider)) {
            throw new NoProviderException('No provider for block "'.$this->getBlock()->getNameInLayout().'"');
        }

        $provider = $this->objectManager->get($provider);

        if (!empty($provider)) {
            return $provider;
        }

        throw new NoProviderException('Empty grid provider for block "'.$this->getBlock()->getNameInLayout().'"');
    }

    public function saveValue(mixed $value): void
    {
        if (!is_array($value)) {
            return;
        }

        if (($value['prepareExport'] ?? false) === true) {
            $this->persistBookmarkDefaults();
            return;
        }

        $needsExistingDefaults = isset($value['reposition']) || ($value['view']['action'] ?? null) === 'save';
        if ($needsExistingDefaults) {
            $this->persistBookmarkDefaults();
        }

        foreach ($this->actionListing->getActions() as $actionName => $action) {
            if (false === $this->actionAuthorization->isAllowed($this->getBlock(), (string)$actionName)) {
                if (array_key_exists($actionName, $value)) {
                    $this->messageManager->addErrorMessage(
                        __('You are not allowed to perform the action "%1".', $actionName)
                    );
                }

                continue;
            }

            $action->execute($this, $value);
        }

        if (!$needsExistingDefaults) {
            $this->persistBookmarkDefaults();
        }
    }

    private function persistBookmarkDefaults(): void
    {
        $viewModel = $this->getViewModel();
        if (!$viewModel instanceof GridViewModel || !$this->readAuthorization->isAllowed($viewModel->getBlock())) {
            return;
        }

        $defaults = $viewModel->getMissingBookmarkDefaults();
        if ($defaults !== []) {
            $viewModel->getState()->saveBookmarkData($defaults);
        }
    }

    protected function getState(): State
    {
        return $this->stateManager->get($this->getNamespace());
    }

    protected function getBlock(): AbstractBlock
    {
        return $this->getViewModel()->getBlock();
    }

    public function getResourceModel(): ?AbstractDb
    {
        $block = $this->getComponent()->getBlock();
        $resourceModelClass = $block->getResourceModel();
        if (empty($resourceModelClass)) {
            $resourceModelClass = $this->getProviderHandler()->getResourceModelClass($this->getProvider());
        }

        if (empty($resourceModelClass)) {
            return null;
        }

        $resourceModel = $this->objectManager->get($resourceModelClass);
        if (false === $resourceModel instanceof AbstractDb) {
            return null;
        }

        return $resourceModel;
    }
}
