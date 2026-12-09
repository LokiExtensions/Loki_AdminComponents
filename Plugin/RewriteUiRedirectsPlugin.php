<?php declare(strict_types=1);

namespace Loki\AdminComponents\Plugin;

use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;

/**
 * When a Loki admin page posts to a core controller (save, delete, mass action), the redirect of that controller
 * (like "*\/*\/edit" from cms/page/save) is rewritten to the matching Loki admin page
 */
class RewriteUiRedirectsPlugin
{
    public const REQUEST_PARAM = 'loki_ui';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly UiUrlRewriter $uiUrlRewriter,
    ) {
    }

    public function beforeSetPath(Redirect $subject, $path, array $params = []): array
    {
        if (false === $this->isLokiRequest() || false === is_string($path)) {
            return [$path, $params];
        }

        $rewrittenPath = $this->uiUrlRewriter->rewritePath($path, $this->getCurrentRoutePath());
        return [$rewrittenPath ?? $path, $params];
    }

    public function beforeSetUrl(Redirect $subject, $url): array
    {
        if (false === $this->isLokiRequest() || false === is_string($url)) {
            return [$url];
        }

        return [$this->uiUrlRewriter->rewriteUrl($url)];
    }

    private function isLokiRequest(): bool
    {
        return $this->request instanceof HttpRequest
            && $this->request->isPost()
            && (string)$this->request->getParam(self::REQUEST_PARAM) === '1';
    }

    private function getCurrentRoutePath(): string
    {
        /** @var HttpRequest $request */
        $request = $this->request;

        return $request->getRouteName().'/'.$request->getControllerName().'/'.$request->getActionName();
    }
}
