<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Rewrites URLs of core admin routes (like cms/page/edit) to the routes of Loki admin pages. Page modules add
 * their rewrites via the DI argument "rewrites" (core route path => Loki route path).
 */
class UiUrlRewriter
{
    /**
     * @param array<string, string> $rewrites
     */
    public function __construct(
        private readonly UiUrlResolver $uiUrlResolver,
        private readonly array $rewrites = [],
    ) {
    }

    /**
     * @param array<string, string> $additionalRewrites
     * @return array<string, string>
     */
    public function getRewrites(array $additionalRewrites = []): array
    {
        return array_merge(
            array_filter($this->rewrites, fn ($to) => is_string($to) && $to !== ''),
            $additionalRewrites
        );
    }

    /**
     * @param array<string, string> $additionalRewrites
     */
    public function rewriteUrl(string $url, array $additionalRewrites = []): string
    {
        return $this->uiUrlResolver->rewriteUrl($url, $this->getRewrites($additionalRewrites));
    }

    /**
     * Rewrites a route path (with wildcards relative to the route of the current controller, like "*\/*\/edit")
     *
     * @return string|null The rewritten route path, or null when there is no rewrite
     */
    public function rewritePath(string $path, string $currentRoutePath): ?string
    {
        $segments = explode('/', trim($path, '/'));
        $currentSegments = explode('/', trim($currentRoutePath, '/'));
        foreach ($segments as $index => $segment) {
            if ($segment === '*' && isset($currentSegments[$index])) {
                $segments[$index] = $currentSegments[$index];
            }
        }

        while (count($segments) < 3) {
            $segments[] = 'index';
        }

        $routePath = implode('/', array_slice($segments, 0, 3));
        foreach ($this->getRewrites() as $from => $to) {
            if ($this->normalize((string)$from) === $routePath) {
                return $to;
            }
        }

        return null;
    }

    private function normalize(string $routePath): string
    {
        $segments = array_values(array_filter(explode('/', trim($routePath, '/')), fn ($s) => $s !== ''));
        while (count($segments) < 3) {
            $segments[] = 'index';
        }

        return implode('/', array_slice($segments, 0, 3));
    }
}
