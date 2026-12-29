<?php

namespace Fluxor\Core\Http;

class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body;
    public array $json;
    public array $headers;
    public array $cookies;
    public array $files;
    public array $server;
    public string $ip;
    public string $userAgent;
    public bool $secure;
    public array $params = [];
    public array $attributes = [];
    private string $routerPath = '';
    private ?array $acceptableContentTypes = null;

    public function __construct(array $attributes = [])
    {
        foreach ($attributes as $key => $value) {
            if (\property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Build the request from PHP's superglobals.
     *
     * @param string $methodField Form field that lets a POST act as PUT, PATCH
     *                            or DELETE (see View::method()).
     */
    public static function fromGlobals(
        string $baseUrl = '',
        string $methodField = '_method',
        ?TrustedProxies $proxies = null
    ): self {
        $proxies ??= new TrustedProxies();
        $method = \strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $override = $_POST[$methodField] ?? null;

        if ($method === 'POST' && \is_string($override)) {
            $override = \strtoupper($override);
            if (\in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        [$body, $files] = self::formFromGlobals($method);

        return new self([
            'method'    => $method,
            'path'      => self::pathFromGlobals($baseUrl),
            'query'     => $_GET,
            'body'      => $body,
            'json'      => self::jsonFromInput(),
            'headers'   => self::headersFromGlobals(),
            'cookies'   => $_COOKIE,
            'files'     => $files,
            'server'    => $_SERVER,
            'ip'        => $proxies->clientIp($_SERVER),
            'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'secure'    => $proxies->isSecure($_SERVER),
        ]);
    }

    private static function pathFromGlobals(string $baseUrl): string
    {
        $url = \parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePath = \parse_url($baseUrl, PHP_URL_PATH) ?: '';

        if ($basePath !== '' && \str_starts_with($url, $basePath)) {
            $url = \substr($url, \strlen($basePath));
        }

        if ($url === '/public' || \str_starts_with($url, '/public/')) {
            $url = \substr($url, 7);
        }

        return '/' . \trim($url, '/');
    }

    /**
     * PHP fills $_POST and $_FILES only for POST; parse other form bodies here.
     * Multipart bodies need request_parse_body(), available from PHP 8.4.
     *
     * @return array{array,array} [fields, files]
     */
    private static function formFromGlobals(string $method): array
    {
        $type = \strtolower(\trim(\explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || !\in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            return [$_POST, $_FILES];
        }

        if ($type === 'application/x-www-form-urlencoded') {
            \parse_str((string) \file_get_contents('php://input'), $fields);

            return [$fields, []];
        }

        if ($type === 'multipart/form-data' && \function_exists('request_parse_body')) {
            try {
                return \request_parse_body();
            } catch (\Throwable) {
                return [[], []]; // Malformed body, or over the configured limits.
            }
        }

        return [$_POST, $_FILES];
    }

    /**
     * Percent-decode route parameters. A "/" is kept encoded in parameters that
     * match one segment, so they can never hold a path unexpectedly.
     *
     * @internal
     * @param array<string,string> $params
     * @return array<string,string>
     */
    public static function decodeParams(array $params, string $pattern): array
    {
        foreach ($params as $name => $value) {
            $value = \rawurldecode($value);
            $params[$name] = \str_contains($pattern, '{' . $name . ':*}')
                ? $value
                : \str_replace('/', '%2F', $value);
        }

        return $params;
    }

    private static function jsonFromInput(): array
    {
        $json = \json_decode((string) \file_get_contents('php://input'), true);

        // Scalar documents (5, "x", null) are valid JSON but not a field map.
        return \is_array($json) ? $json : [];
    }

    private static function headersFromGlobals(): array
    {
        if (\function_exists('getallheaders')) {
            return \getallheaders();
        }

        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (\str_starts_with($name, 'HTTP_')) {
                $key = \str_replace(' ', '-', \ucwords(\strtolower(\str_replace('_', ' ', \substr($name, 5)))));
                $headers[$key] = $value;
            }
        }

        return $headers;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function setRouterPath(string $path): void
    {
        $this->routerPath = $path;
    }

    public function getRouterPath(): string
    {
        return $this->routerPath;
    }

    public function param(string $key, $default = null)
    {
        return $this->params[$key] ?? $default;
    }

    public function input(string $key, $default = null)
    {
        return $this->body[$key] ?? $this->json[$key] ?? $this->query[$key] ?? $default;
    }

    public function all(): array
    {
        return [...$this->query, ...$this->body, ...$this->json];
    }

    public function only(array $keys): array
    {
        $all = $this->all();
        return array_intersect_key($all, array_flip($keys));
    }

    public function except(array $keys): array
    {
        $all = $this->all();
        return array_diff_key($all, array_flip($keys));
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->all());
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);
        return !empty($value) || $value === '0' || $value === 0;
    }

    public function missing(string $key): bool
    {
        return !$this->has($key);
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('Authorization', '');
        if (\stripos($header, 'Bearer ') === 0) {
            return \substr($header, 7);
        }
        return null;
    }

    /**
     * Read a request header by name, ignoring case.
     */
    public function header(string $name, ?string $default = null): ?string
    {
        foreach ($this->headers ?? [] as $key => $value) {
            if (\strcasecmp((string) $key, $name) === 0) {
                return (string) $value;
            }
        }
        return $default;
    }

    public function isJson(): bool
    {
        $contentType = $this->header('Content-Type', '');
        return \str_contains(\strtolower($contentType), 'application/json');
    }

    public function wantsJson(): bool
    {
        return $this->isJson() || $this->accepts('application/json');
    }

    public function expectsHtml(): bool
    {
        return $this->accepts('text/html') || $this->accepts('*/*');
    }

    /**
     * Whether the Accept header lists the type, whatever its parameters (";q=0.9").
     */
    private function accepts(string $type): bool
    {
        foreach ($this->getAcceptableContentTypes() as $accepted) {
            if (\strtolower(\trim(\explode(';', $accepted)[0])) === $type) {
                return true;
            }
        }
        return false;
    }

    public function getAcceptableContentTypes(): array
    {
        if ($this->acceptableContentTypes === null) {
            $accept = $this->header('Accept', '*/*');
            $this->acceptableContentTypes = \array_map('trim', \explode(',', $accept));
        }
        return $this->acceptableContentTypes;
    }

    public function is(string $pattern): bool
    {
        $pattern = \str_replace('/', '\/', $pattern);
        $pattern = \preg_replace('/\{[^}]+\}/', '[^\/]+', $pattern);
        return (bool) \preg_match('#^' . $pattern . '$#', $this->path);
    }

    public function session(?string $key = null, $default = null)
    {
        if (\session_status() !== PHP_SESSION_ACTIVE) {
            \session_start();
        }

        if ($key === null) {
            return $_SESSION;
        }

        return $_SESSION[$key] ?? $default;
    }

    public function validateCsrf(): bool
    {
        // "_token" is the field View::csrfField() renders.
        $token = $this->input('_token')
            ?? $this->input('csrf_token')
            ?? $this->header('X-CSRF-TOKEN')
            ?? $this->header('X-XSRF-TOKEN');

        $sessionToken = $this->session('csrf_token');

        return \is_string($token)
            && \is_string($sessionToken)
            && $sessionToken !== ''
            && \hash_equals($sessionToken, $token);
    }

    public function isAuthenticated(): bool
    {
        return !empty($this->session('user'));
    }

    public function user()
    {
        return $this->session('user');
    }

    public function isMethod(string $method): bool
    {
        return \strtoupper($method) === $this->method;
    }

    public function isSecure(): bool
    {
        return $this->secure;
    }

    public function getClientIp(): string
    {
        return $this->ip;
    }

    public function getUserAgent(): string
    {
        return $this->userAgent;
    }

    public function setAttribute(string $key, $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key, $default = null)
    {
        return $this->attributes[$key] ?? $default;
    }

    public function hasAttribute(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    public function __get(string $name)
    {
        return $this->input($name);
    }

    public function __isset(string $name): bool
    {
        return $this->has($name);
    }
}