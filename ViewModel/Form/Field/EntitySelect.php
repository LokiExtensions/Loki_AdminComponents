<?php declare(strict_types=1);

namespace Loki\AdminComponents\ViewModel\Form\Field;

use Loki\AdminComponents\Acl\ReadAuthorization;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\AdminComponents\Component\Grid\GridContext;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\EntitySelectInterface;
use Loki\AdminComponents\Form\Field\FieldTypeInterface;
use Loki\AdminComponents\Grid\Column\Column;
use Loki\Components\Component\Component;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;

class EntitySelect implements ArgumentInterface
{
    private const MAX_ANCESTOR_DEPTH = 10;

    private ?GridViewModel $gridViewModel = null;

    private ?AbstractBlock $gridBlock = null;

    public function __construct(
        private AbstractBlock $block,
        private ReadAuthorization $readAuthorization,
    ) {
    }

    public function getField(): Field
    {
        return $this->block->getField();
    }

    public function getButtonLabel(): string
    {
        $buttonLabel = $this->getField()->getButtonLabel();
        if (!empty($buttonLabel)) {
            return $buttonLabel;
        }

        return 'Select entity';
    }

    public function getModalTitle(): string
    {
        $modalTitle = $this->getField()->getModalTitle();
        if (!empty($modalTitle)) {
            return $modalTitle;
        }

        return $this->getButtonLabel();
    }

    public function getColumns(): array
    {
        if (false === $this->isAllowed()) {
            return [];
        }

        $columns = $this->getGridViewModel()->getVisibleColumns();
        return array_filter($columns, function (Column $column) {
            return $column->getCode() !== 'ids';
        });
    }

    public function getCurrentItem(): ?DataObject
    {
        $currentValue = $this->getCurrentValue();
        if ((false === is_string($currentValue) && false === is_int($currentValue)) || $currentValue === '') {
            return null;
        }

        if (false === $this->isAllowed()) {
            return null;
        }

        return $this->getGridViewModel()->getCurrentItem($currentValue);
    }

    private function getCurrentValue(): mixed
    {
        $field = $this->getField();
        if ($field->getScope() !== 'item') {
            return null;
        }

        $formViewModel = $this->getFormViewModel();
        if (false === $formViewModel instanceof FormViewModel) {
            return null;
        }

        return $formViewModel->getItemValue($field->getCode());
    }

    private function getFormViewModel(): ?FormViewModel
    {
        $block = $this->block;
        for ($depth = 0; $depth < self::MAX_ANCESTOR_DEPTH && $block instanceof AbstractBlock; $depth++) {
            foreach ([$block->getData('ancestor_view_model'), $block->getData('view_model')] as $viewModel) {
                if ($viewModel instanceof FormViewModel) {
                    return $viewModel;
                }
            }

            $block = $block->getData('ancestor_block');
        }

        return null;
    }

    private function isAllowed(): bool
    {
        return $this->readAuthorization->isAllowed($this->getGridBlock());
    }

    public function getFieldType(): FieldTypeInterface|EntitySelectInterface
    {
        return $this->getField()->getFieldType();
    }

    public function getJsData(): array
    {
        $item = $this->getCurrentItem();

        return [
            'ajaxUrl' => $this->getAjaxUrl(),
            'valueCode' => $this->getValueCode(),
            'idField' => $this->getFieldType()->getIdField(),
            'previewValue' => $this->getFieldType()->getPreviewValue($item),
            'previewTemplate' => $this->getFieldType()->getPreviewTemplate(),
            'popupUrl' => $this->getPopupUrl(),
            'entityType' => (string)$this->getField()->getData('entity_type'),
            'sortField' => $this->getSortField(),
            'sortDirection' => $this->getSortDirection(),
        ];
    }

    public function getSortField(): string
    {
        $sortField = (string)$this->getField()->getData('sort_field');
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $sortField)) {
            return '';
        }

        return $sortField;
    }

    public function getSortDirection(): string
    {
        if (strtoupper((string)$this->getField()->getData('sort_direction')) === 'ASC') {
            return 'ASC';
        }

        return 'DESC';
    }

    public function getJsonData(): string
    {
        return (string)json_encode(
            $this->getJsData(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );
    }

    private function getNamespace(): string
    {
        return (string)$this->getField()->getNamespace();
    }

    private function getGridViewModel(): GridViewModel
    {
        if ($this->gridViewModel instanceof GridViewModel) {
            return $this->gridViewModel;
        }

        $block = $this->getGridBlock();
        $resourceModel = $this->getField()->getResourceModel();
        if ($resourceModel) {
            $block->setResourceModel($resourceModel);
        }

        $provider = $this->getField()->getProvider();
        if ($provider) {
            $block->setProvider($provider);
        }

        /** @var Component $component */
        $component = ObjectManager::getInstance()->create(Component::class, [
            'name' => $block->getNameInLayout(),
            'viewModelClass' => GridViewModel::class,
            'repositoryClass' => GridRepository::class,
            'context' => ObjectManager::getInstance()->create(GridContext::class),
        ]);

        /** @var GridViewModel $gridViewModel */
        $gridViewModel = $component->getViewModel();
        $this->gridViewModel = $gridViewModel;

        return $gridViewModel;
    }

    private function getGridBlock(): AbstractBlock
    {
        if ($this->gridBlock instanceof AbstractBlock) {
            return $this->gridBlock;
        }

        /** @var Template $block */
        $block = $this->block->getLayout()->createBlock(Template::class);
        $block->setNamespace($this->getNamespace());
        $block->setAclResource((string)$this->getField()->getData('acl_resource'));
        $this->gridBlock = $block;

        return $block;
    }

    public function getValueCode(): string
    {
        return $this->getField()->getScope() . '.' . $this->getField()->getCode();
    }

    public function getPopupUrl(): string
    {
        $entityType = $this->getField()->getData('entity_type');
        if (false === is_string($entityType) || $entityType === '' || false === $this->isAllowed()) {
            return '';
        }

        return $this->block->getUrl('loki_admin_components/index/entity', ['entity_type' => $entityType]);
    }

    public function getAjaxUrl(): string
    {
        return $this->block->getUrl('mui/index/render') . '?'.http_build_query([
                'namespace' => $this->getNamespace(),
                //'sorting[field]' => 'entity_id',
                //'sorting[direction]' => 'asc',
                'keywordUpdated' => false,
                'filters[placeholder]' => true,
                'paging[pageSize]' => 20,
                'paging[current]' => 1,
                'isAjax' => 'true',
            ]);
    }
}
