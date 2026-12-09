<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;

/**
 * Resolves the URLs of a UI component (button paths like "*\/*\/new" and absolute row action URLs) and optionally
 * rewrites them from core admin routes (like cms/page/edit) to Loki admin routes
 */
class UiUrlResolver
{
    public function __construct(
        private readonly BackendUrlInterface $backendUrl,
        private readonly FrontNameResolver $frontNameResolver,
    ) {
    }

    /**
     * @param string $path Route path like "*\/*\/new" or "cms/page/new"
     * @param string $routeBase Route and controller to replace wildcards with, like "cms/page"
     * @param array<string, string> $rewrites Route paths ("cms/page/edit") mapped to other route paths
     */
    public function resolvePath(string $path, string $routeBase = '', array $rewrites = [], array $params = []): string
    {
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $this->rewriteUrl($path, $rewrites);
        }

        $routePath = $this->replaceWildcards($path, $routeBase);
        $routePath = $this->applyRewrites($routePath, $rewrites);

        return $this->backendUrl->getUrl($routePath, $params);
    }

    /**
     * @param array<string, string> $rewrites Route paths ("cms/page/edit") mapped to other route paths
     */
    public function rewriteUrl(string $url, array $rewrites): string
    {
        if (empty($rewrites)) {
            return $url;
        }

        $parsedUrl = $this->parseUrl($url);
        if ($parsedUrl === null) {
            return $url;
        }

        [$routePath, $params] = $parsedUrl;
        $rewrittenPath = $this->applyRewrites($routePath, $rewrites);
        if ($rewrittenPath === $routePath) {
            return $url;
        }

        return $this->backendUrl->getUrl($rewrittenPath, $params);
    }

    /**
     * @return array{0: string, 1: array<string, string>}|null Route path and parameters of an admin URL
     */
    public function parseUrl(string $url): ?array
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path), fn ($segment) => $segment !== ''));
        $frontName = (string)$this->frontNameResolver->getFrontName(true);
        $index = array_search($frontName, $segments, true);
        if ($index === false) {
            return null;
        }

        $segments = array_slice($segments, (int)$index + 1);
        if (count($segments) < 1) {
            return null;
        }

        $routeSegments = array_slice($segments, 0, 3);
        while (count($routeSegments) < 3) {
            $routeSegments[] = 'index';
        }

        $params = [];
        $paramSegments = array_slice($segments, 3);
        for ($i = 0; $i + 1 < count($paramSegments); $i += 2) {
            $name = urldecode($paramSegments[$i]);
            if ($name === BackendUrlInterface::SECRET_KEY_PARAM_NAME) {
                continue;
            }

            $params[$name] = urldecode($paramSegments[$i + 1]);
        }

        parse_str((string)parse_url($url, PHP_URL_QUERY), $queryParams);
        if (!empty($queryParams)) {
            $params['_query'] = $queryParams;
        }

        return [implode('/', $routeSegments), $params];
    }

    private function replaceWildcards(string $path, string $routeBase): string
    {
        $segments = explode('/', trim($path, '/'));
        $baseSegments = $routeBase !== '' ? explode('/', trim($routeBase, '/')) : [];
        foreach ($segments as $index => $segment) {
            if ($segment === '*' && isset($baseSegments[$index])) {
                $segments[$index] = $baseSegments[$index];
            }
        }

        return implode('/', $segments);
    }

    private function applyRewrites(string $routePath, array $rewrites): string
    {
        $normalizedPath = $this->normalizeRoutePath($routePath);
        foreach ($rewrites as $from => $to) {
            if (is_string($to) && $to !== '' && $this->normalizeRoutePath((string)$from) === $normalizedPath) {
                return $to;
            }
        }

        return $routePath;
    }

    private function normalizeRoutePath(string $routePath): string
    {
        $segments = array_values(array_filter(explode('/', trim($routePath, '/')), fn ($s) => $s !== ''));
        while (count($segments) < 3) {
            $segments[] = 'index';
        }

        return implode('/', array_slice($segments, 0, 3));
    }
}
