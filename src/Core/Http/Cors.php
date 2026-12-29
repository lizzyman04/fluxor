<?php

namespace Fluxor\Core\Http;

class Cors
{
    private array $config = [
        'allowed_origins' => ['*'],
        'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'User-Agent'],
        'exposed_headers' => [],
        'max_age' => 86400,
        'supports_credentials' => false,
    ];

    private bool $enabled = true;
    private array $routeConfigs = [];

    public function __construct(array $config = [])
    {
        $this->config = [...$this->config, ...$config];
    }

    public function enable(): self
    {
        $this->enabled = true;
        return $this;
    }

    public function disable(): self
    {
        $this->enabled = false;
        return $this;
    }

    public function configure(array $config): self
    {
        $this->config = [...$this->config, ...$config];
        return $this;
    }

    public function forRoute(string $routePattern, array $config): self
    {
        $this->routeConfigs[$routePattern] = [...$this->config, ...$config];
        return $this;
    }

    public function allowOrigin(string $origin): self
    {
        $this->config['allowed_origins'] = [$origin];
        return $this;
    }

    public function allowOrigins(array $origins): self
    {
        $this->config['allowed_origins'] = $origins;
        return $this;
    }

    public function allowCredentials(bool $allow = true): self
    {
        $this->config['supports_credentials'] = $allow;
        return $this;
    }

    public function apply(Request $request, ?string $routePath = null): ?Response
    {
        if (!$this->enabled) {
            return null;
        }

        $config = $this->getConfigForRoute($routePath);
        $origin = $request->header('Origin');

        if (!$origin) {
            return null;
        }

        if (!$this->isOriginAllowed($origin, $config)) {
            // Browsers also send Origin on same-origin POSTs; those are not CORS.
            if ($this->isSameOrigin($origin, $request)) {
                return null;
            }
            return Response::error('CORS origin not allowed', 403);
        }

        if ($request->method === 'OPTIONS') {
            return $this->handlePreflight($request, $config, $origin);
        }

        $this->applyHeaders($config, $origin);
        return null;
    }

    private function getConfigForRoute(?string $routePath): array
    {
        if ($routePath === null) {
            return $this->config;
        }

        // An exact match beats a wildcard registered earlier.
        if (isset($this->routeConfigs[$routePath])) {
            return $this->routeConfigs[$routePath];
        }

        foreach ($this->routeConfigs as $pattern => $config) {
            if ($this->matchesPattern($pattern, $routePath)) {
                return $config;
            }
        }

        return $this->config;
    }

    private function matchesPattern(string $pattern, string $path): bool
    {
        $pattern = \preg_quote($pattern, '#');
        $pattern = \str_replace('\\*', '.*', $pattern);
        return (bool) \preg_match("#^{$pattern}$#", $path);
    }

    private function isOriginAllowed(string $origin, array $config): bool
    {
        $allowed = $config['allowed_origins'];
        
        if (\in_array('*', $allowed, true)) {
            return true;
        }

        return \in_array($origin, $allowed, true);
    }

    private function handlePreflight(Request $request, array $config, string $origin): Response
    {
        $requestMethod = $request->header('Access-Control-Request-Method');
        $requestHeaders = $request->header('Access-Control-Request-Headers');

        if ($requestMethod && !\in_array($requestMethod, $config['allowed_methods'], true)) {
            return Response::error('Method not allowed', 405);
        }

        $response = Response::text('', 204);
        $response->header('Access-Control-Allow-Origin', $this->getAllowOriginHeader($config, $origin));
        if (!$this->allowsAnyOrigin($config)) {
            $response->header('Vary', 'Origin');
        }
        $response->header('Access-Control-Allow-Methods', \implode(', ', $config['allowed_methods']));
        $response->header('Access-Control-Max-Age', (string) $config['max_age']);

        if ($requestHeaders) {
            $response->header('Access-Control-Allow-Headers', $requestHeaders);
        } elseif (!empty($config['allowed_headers'])) {
            $response->header('Access-Control-Allow-Headers', \implode(', ', $config['allowed_headers']));
        }

        if ($config['supports_credentials']) {
            $response->header('Access-Control-Allow-Credentials', 'true');
        }

        if (!empty($config['exposed_headers'])) {
            $response->header('Access-Control-Expose-Headers', \implode(', ', $config['exposed_headers']));
        }

        return $response;
    }

    private function applyHeaders(array $config, string $origin): void
    {
        if (!\headers_sent()) {
            \header("Access-Control-Allow-Origin: {$this->getAllowOriginHeader($config, $origin)}");
            if (!$this->allowsAnyOrigin($config)) {
                \header('Vary: Origin', false);
            }
            \header("Access-Control-Allow-Methods: " . \implode(', ', $config['allowed_methods']));
            \header("Access-Control-Allow-Headers: " . \implode(', ', $config['allowed_headers']));
            \header("Access-Control-Max-Age: {$config['max_age']}");

            if ($config['supports_credentials']) {
                \header('Access-Control-Allow-Credentials: true');
            }

            if (!empty($config['exposed_headers'])) {
                \header('Access-Control-Expose-Headers: ' . \implode(', ', $config['exposed_headers']));
            }
        }
    }

    /**
     * The header carries a single origin, so an allowlist echoes back the
     * (already validated) origin of this request.
     */
    private function getAllowOriginHeader(array $config, string $origin): string
    {
        return $this->allowsAnyOrigin($config) ? '*' : $origin;
    }

    private function allowsAnyOrigin(array $config): bool
    {
        return \in_array('*', $config['allowed_origins'], true);
    }

    private function isSameOrigin(string $origin, Request $request): bool
    {
        $host = \parse_url($origin, PHP_URL_HOST);
        $port = \parse_url($origin, PHP_URL_PORT);

        if (!\is_string($host)) {
            return false;
        }

        $authority = $host . (\is_int($port) ? ':' . $port : '');

        return \strcasecmp($authority, (string) $request->header('Host')) === 0;
    }
}
