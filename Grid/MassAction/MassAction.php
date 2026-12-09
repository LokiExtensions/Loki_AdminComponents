<?php declare(strict_types=1);

namespace Loki\AdminComponents\Grid\MassAction;

use Magento\Framework\UrlFactory;

class MassAction implements MassActionInterface
{
    public function __construct(
        protected UrlFactory $urlFactory,
        protected string $label,
        protected string $url,
        protected array $urlParameters = [],
        protected array $data = [],
    ) {
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getUrl(): string
    {
        if ($this->url === '' || preg_match('#^(https?:)?//#i', $this->url)) {
            return $this->url;
        }

        return $this->urlFactory->create()->getUrl($this->url, $this->getUrlParameters());
    }

    public function getAclResource(): string
    {
        $aclResource = $this->data['acl_resource'] ?? '';

        return is_string($aclResource) ? $aclResource : '';
    }

    public function getConfirm(): string
    {
        $confirm = $this->data['confirm'] ?? '';

        return is_string($confirm) ? $confirm : '';
    }

    /**
     * @return MassActionInterface[]
     */
    public function getSubActions(): array
    {
        $subActions = [];
        foreach ((array)($this->data['actions'] ?? []) as $subAction) {
            if ($subAction instanceof MassActionInterface) {
                $subActions[] = $subAction;
                continue;
            }

            if (false === is_array($subAction) || empty($subAction['label'])) {
                continue;
            }

            $subActions[] = new self(
                $this->urlFactory,
                (string)$subAction['label'],
                (string)($subAction['url'] ?? ''),
                (array)($subAction['url_parameters'] ?? []),
                $subAction
            );
        }

        return $subActions;
    }

    protected function getUrlParameters(): array
    {
        return $this->urlParameters;
    }
}
