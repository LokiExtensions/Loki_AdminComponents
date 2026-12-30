<?php declare(strict_types=1);

namespace Loki\AdminComponents\Plugin;

use Loki\AdminComponents\UiComponent\EditorValidator;
use Loki\AdminComponents\UiComponent\ListingDefinition;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * The inline editor of a Loki grid on a UI component listing posts to the core inlineEdit controller, which does not
 * validate anything on the server. This guard applies the validation rules of the column editors of the listing
 * (like `required-entry`) to such a post, before the core controller saves the items.
 */
class GuardInlineEditPlugin
{
    public const NAMESPACE_PARAM = 'loki_inline_edit_namespace';

    public function __construct(
        private readonly ListingDefinitionProvider $listingDefinitionProvider,
        private readonly EditorValidator $editorValidator,
        private readonly JsonFactory $jsonFactory,
        private readonly Session $authSession,
    ) {
    }

    public function aroundDispatch(FrontController $subject, callable $proceed, RequestInterface $request)
    {
        $messages = $this->validate($request);
        if (empty($messages)) {
            return $proceed($request);
        }

        return $this->jsonFactory->create()->setData(['messages' => $messages, 'error' => true]);
    }

    /**
     * @return string[]
     */
    private function validate(RequestInterface $request): array
    {
        if (false === $request instanceof HttpRequest || false === $request->isPost()) {
            return [];
        }

        $namespace = $request->getParam(self::NAMESPACE_PARAM);
        $items = $request->getParam('items');
        if (!is_string($namespace) || $namespace === '' || !is_array($items) || empty($items)) {
            return [];
        }

        if (false === $this->authSession->isLoggedIn()) {
            return [];
        }

        try {
            $definition = $this->listingDefinitionProvider->get($namespace);
        } catch (\Throwable) {
            return [];
        }

        return $this->validateItems($definition, $items);
    }

    /**
     * @return string[]
     */
    private function validateItems(ListingDefinition $definition, array $items): array
    {
        $messages = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            foreach ($item as $columnName => $value) {
                $column = $definition->getColumn((string)$columnName);
                $rules = $this->editorValidator->getRules($column['editor'] ?? false);
                $error = $this->editorValidator->validate($rules, $value);
                if ($error !== null) {
                    $messages[] = ($column['label'] ?? $columnName).': '.$error;
                }
            }
        }

        return array_values(array_unique($messages));
    }
}
