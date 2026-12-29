<?php

namespace Fluxor\Core\Routing;

use Fluxor\Core\App;
use Fluxor\Core\App\ExceptionHandler;
use Fluxor\Core\Http\Cors;
use Fluxor\Core\Http\Request;
use Fluxor\Core\Http\Response;
use Fluxor\Helpers\HttpStatusCode;
use Fluxor\Exceptions\AppException;
use Fluxor\Exceptions\HttpException;
use Fluxor\Exceptions\NotFoundException;

class Flow
{
    private static array $handlers = [];
    private static array $middlewares = [];
    private static ?string $currentMethod = null;
    private static ?string $currentName = null;
    private static bool $executed = false;
    private static array $patternCache = [];
    private static ?string $viewsPath = null;
    private static ?string $currentFile = null;

    /** @internal File names recognised as error handlers, and their status. */
    public const ERROR_TYPE_MAP = [
        'bad-request'        => HttpStatusCode::BAD_REQUEST,
        'unauthorized'       => HttpStatusCode::UNAUTHORIZED,
        'payment-required'   => HttpStatusCode::PAYMENT_REQUIRED,
        'forbidden'          => HttpStatusCode::FORBIDDEN,
        'not-found'          => HttpStatusCode::NOT_FOUND,
        'not-allowed'        => HttpStatusCode::METHOD_NOT_ALLOWED,
        'not-acceptable'     => HttpStatusCode::NOT_ACCEPTABLE,
        'conflict'           => HttpStatusCode::CONFLICT,
        'gone'               => HttpStatusCode::GONE,
        'too-many-requests'  => HttpStatusCode::TOO_MANY_REQUESTS,
        'server-error'       => HttpStatusCode::INTERNAL_SERVER_ERROR,
        'service-unavailable'=> HttpStatusCode::SERVICE_UNAVAILABLE,
        'validation-error'   => HttpStatusCode::UNPROCESSABLE_ENTITY,
        'csrf-error'         => 419,
    ];

    public static function setCurrentFile(string $file): void
    {
        self::$currentFile = \str_replace('\\', '/', $file);
    }

    public static function setViewsPath(string $path): void
    {
        self::$viewsPath = \rtrim($path, '/\\');
    }

    public static function __callStatic($method, $args): self
    {
        $instance = new static();
        return $instance->method(\strtoupper($method));
    }

    public function method(string $method): self
    {
        self::$currentMethod = \strtoupper($method);
        return $this;
    }

    public function name(string $name): self
    {
        self::$currentName = $name;
        return $this;
    }

    public function do(callable $handler): void
    {
        $this->validateMethod();

        $pattern = $this->detectPatternFromFile();
        $key     = self::buildKey(self::$currentMethod, $pattern);

        self::$handlers[$key] = [
            'handler' => $handler,
            'method'  => self::$currentMethod,
            'pattern' => $pattern,
            'name'    => self::$currentName,
        ];

        $this->resetState();
    }

    public function to(string $controllerClass, ?string $method = null): void
    {
        $this->validateMethod();
        $method = $method ?: \strtolower(self::$currentMethod);

        $this->do(function ($req) use ($controllerClass, $method) {
            if (!\class_exists($controllerClass)) {
                throw new AppException("Controller not found: {$controllerClass}");
            }

            $controller = new $controllerClass();

            if (!\method_exists($controller, $method)) {
                throw new AppException("Method {$method} not found in {$controllerClass}");
            }

            return $controller->$method($req);
        });
    }

    public static function use(callable $middleware): void
    {
        self::$middlewares[] = $middleware;
    }

    public static function any(callable $handler): void
    {
        self::$handlers['ANY'] = [
            'handler' => $handler,
            'method'  => 'ANY',
            'pattern' => null,
            'name'    => null,
        ];
    }

    public static function cors(?array $config = null): Cors
    {
        $app = App::getInstance();
        if (!$app) {
            throw new AppException('Application not initialized');
        }

        $cors = $app->cors();

        if ($config !== null) {
            $instance = new static();
            $pattern  = $instance->detectPatternFromFile();

            if ($pattern && $pattern !== '/') {
                $cors->forRoute($pattern, $config);
            } else {
                $cors->configure($config);
            }
        }

        return $cors;
    }

    public static function execute(Request $request)
    {
        if (self::$executed) {
            self::resetForNewRequest();
        }

        foreach (self::$middlewares as $middleware) {
            $result = $middleware($request);

            if ($result instanceof Response) {
                return $result;
            }

            if ($result === false) {
                return Response::error('Middleware blocked request', 403);
            }
        }

        $handler = self::findHandler($request);

        if ($handler) {
            try {
                $response        = $handler($request);
                self::$executed  = true;
                return $response;
            } catch (NotFoundException $e) {
                self::$executed = true;
                return self::handleNotFound($request, $e);
            } catch (HttpException $e) {
                self::$executed = true;
                return self::handleHttpException($request, $e);
            } catch (\Throwable $e) {
                self::$executed = true;
                return self::handleError($request, $e);
            }
        }

        self::$executed = true;
        return self::handleNotFound($request);
    }

    private static function resetForNewRequest(): void
    {
        if (\php_sapi_name() === 'cli' || \defined('PHPUNIT_RUNNING')) {
            return;
        }

        self::$executed = false;

        if (\count(self::$patternCache) > 100) {
            self::$patternCache = [];
        }
    }

    private static function findHandler(Request $request): ?callable
    {
        $method   = $request->method;
        $path     = $request->path;
        $exactKey = self::buildKey($method, $path);

        // HEAD falls back to the GET handler; PHP discards the body.
        if ($method === 'HEAD' && !\in_array('HEAD', \array_column(self::$handlers, 'method'), true)) {
            $method   = 'GET';
            $exactKey = self::buildKey($method, $path);
        }

        if (isset(self::$handlers[$exactKey])) {
            return self::$handlers[$exactKey]['handler'];
        }

        foreach (self::$handlers as $key => $route) {
            if ($route['method'] !== $method && $route['method'] !== 'ANY') {
                continue;
            }

            if (empty($route['pattern'])) {
                continue;
            }

            if (self::matchesPattern($route['pattern'], $path, $params)) {
                $request->setParams($params);
                return $route['handler'];
            }
        }

        if (isset(self::$handlers['ANY'])) {
            return self::$handlers['ANY']['handler'];
        }

        return null;
    }

    private static function matchesPattern(string $pattern, string $path, ?array &$params = []): bool
    {
        $parts = \preg_split('/(\{[a-zA-Z_][a-zA-Z0-9_]*(?::\*)?\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';

        foreach ($parts as $part) {
            if (\preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*):\*\}$/', $part, $m)) {
                $regex .= '(?P<' . $m[1] . '>.+)';
            } elseif (\preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $part, $m)) {
                $regex .= '(?P<' . $m[1] . '>[^/]+)';
            } else {
                $regex .= \preg_quote($part, '#');
            }
        }

        $regex = '#^' . $regex . '$#';

        if (\preg_match($regex, $path, $matches)) {
            $params = \array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return true;
        }

        return false;
    }

    private function detectPatternFromFile(): string
    {
        try {
            $app        = App::make();
            $routerPath = $app->getConfig()['router_path'] ?? $app->getBasePath() . '/app/router';
            if (self::$viewsPath === null) {
                self::$viewsPath = $app->getConfig()['views_path'] ?? $app->getBasePath() . '/src/Views';
            }
        } catch (\Throwable $e) {
            $routerPath = \getcwd() . '/app/router';
        }

        $routerPath = \rtrim(\str_replace('\\', '/', $routerPath), '/');

        // Usa o ficheiro definido pelo Dispatcher — sem debug_backtrace
        $file = self::$currentFile;

        // Fallback para backtrace (ex: quando Flow é usado fora do Dispatcher)
        if ($file === null || !\str_starts_with($file, $routerPath)) {
            $file = $this->detectFileFromBacktrace($routerPath);
        }

        if ($file === null) {
            return '/';
        }

        return $this->buildPatternFromFile($file, $routerPath);
    }

    private function detectFileFromBacktrace(string $routerPath): ?string
    {
        $trace = \debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        foreach ($trace as $frame) {
            if (!isset($frame['file'])) {
                continue;
            }

            $file = \str_replace('\\', '/', $frame['file']);

            if (\str_starts_with($file, $routerPath)) {
                return $file;
            }
        }

        return null;
    }

    private function buildPatternFromFile(string $file, string $routerPath): string
    {
        $relativePath = \substr($file, \strlen($routerPath) + 1);
        $pathParts    = \explode('/', $relativePath);
        $fileName     = \basename(\array_pop($pathParts), '.php');

        $filteredParts = \array_values(\array_filter($pathParts, static function (string $part): bool {
            return !\preg_match('/^\([^)]+\)$/', $part);
        }));

        $segmentMapper = static function (string $part): string {
            $part = \preg_replace_callback('/\[\.\.\.([a-zA-Z_][a-zA-Z0-9_]*)\]/', static function (array $m): string {
                return '{' . $m[1] . ':*}';
            }, $part);
            return \preg_replace_callback('/\[([a-zA-Z_][a-zA-Z0-9_]*)\]/', static function (array $m): string {
                return '{' . $m[1] . '}';
            }, $part);
        };

        $mappedFileName = $segmentMapper($fileName);

        if (empty($filteredParts)) {
            return $mappedFileName === 'index' ? '/' : '/' . $mappedFileName;
        }

        $pattern = '/' . \implode('/', \array_map($segmentMapper, $filteredParts));

        if ($mappedFileName !== 'index') {
            $pattern .= '/' . $mappedFileName;
        }

        return $pattern;
    }

    private static function handleNotFound(Request $request, ?NotFoundException $e = null)
    {
        $response = self::findErrorHandler('not-found', $request, [
            'requested_path' => $request->path,
            'exception'      => $e,
        ]);

        if ($response) {
            return $response;
        }

        if ($request->wantsJson()) {
            return Response::error('Not Found', 404);
        }

        return self::renderErrorPage(404, 'Not Found');
    }

    private static function handleHttpException(Request $request, HttpException $e)
    {
        $statusCode = $e->getStatusCode();
        $errorType  = self::getErrorTypeFromStatusCode($statusCode);

        if ($statusCode >= 500) {
            ExceptionHandler::report($e);
        }

        $response = self::findErrorHandler($errorType, $request, [
            'exception'   => $e,
            'status_code' => $statusCode,
        ]);

        if ($response) {
            return $response;
        }

        if ($request->wantsJson()) {
            return Response::error($e->getMessage(), $statusCode);
        }

        return self::renderErrorPage($statusCode, $e->getMessage());
    }

    private static function handleError(Request $request, \Throwable $e)
    {
        $statusCode = $e instanceof AppException && $e->getCode() >= 400
            ? $e->getCode()
            : HttpStatusCode::INTERNAL_SERVER_ERROR;

        if ($statusCode >= 500) {
            ExceptionHandler::report($e);
        }

        $showDetails = false;
        try {
            $app         = App::getInstance();
            $showDetails = $app && $app->isDevelopment() && $app->isDebug();
        } catch (\Throwable $ignored) {
        }

        if ($showDetails) {
            return Response::json([
                'error'   => \get_class($e),
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTrace(),
            ], $statusCode);
        }

        return self::renderErrorPage($statusCode, HttpStatusCode::message($statusCode));
    }

    private static function renderErrorPage(int $statusCode, string $message): Response
    {
        if (self::$viewsPath === null) {
            try {
                $app             = App::make();
                self::$viewsPath = $app->getConfig()['views_path'] ?? $app->getBasePath() . '/src/Views';
            } catch (\Throwable $e) {
                self::$viewsPath = \getcwd() . '/src/Views';
            }
        }

        $candidates = [
            self::$viewsPath . "/errors/{$statusCode}.php",
            self::$viewsPath . '/errors/common.php',
            \dirname(__DIR__) . '/Resources/views/errors/common.php',
        ];

        foreach ($candidates as $viewFile) {
            if (\file_exists($viewFile)) {
                \ob_start();
                (static function (string $f, int $statusCode, string $message): void {
                    \extract(['statusCode' => $statusCode, 'message' => $message]);
                    include $f;
                })($viewFile, $statusCode, $message);
                return Response::html(\ob_get_clean(), $statusCode);
            }
        }

        return Response::text("{$statusCode}\n" . \htmlspecialchars($message), $statusCode);
    }

    private static function findErrorHandler(string $type, Request $request, array $context = [])
    {
        try {
            $app        = App::make();
            $config     = $app->getConfig();
            $routerPath = $config['router_path'] ?? '';
        } catch (\Throwable $e) {
            $routerPath = '';
        }

        $currentPath = $request->getRouterPath();

        while ($currentPath && $currentPath !== $routerPath && $currentPath !== \dirname($currentPath)) {
            foreach ([$type, self::getStatusCodeFromType($type)] as $name) {
                if (!$name) {
                    continue;
                }

                $errorFile = $currentPath . '/' . $name . '.php';

                if (\file_exists($errorFile)) {
                    $handler = include $errorFile;
                    if (\is_callable($handler)) {
                        $request->setParams([...$request->params, ...$context]);
                        return $handler($request);
                    }
                }
            }

            $currentPath = \dirname($currentPath);
        }

        if ($routerPath) {
            $rootErrorFile = $routerPath . '/' . $type . '.php';
            if (\file_exists($rootErrorFile)) {
                $handler = include $rootErrorFile;
                if (\is_callable($handler)) {
                    $request->setParams([...$request->params, ...$context]);
                    return $handler($request);
                }
            }
        }

        return null;
    }

    private static function getStatusCodeFromType(string $type): ?int
    {
        return self::ERROR_TYPE_MAP[$type] ?? null;
    }

    private static function getErrorTypeFromStatusCode(int $statusCode): string
    {
        $map = \array_flip(self::ERROR_TYPE_MAP);
        return $map[$statusCode] ?? 'server-error';
    }

    private static function buildKey(string $method, string $pattern): string
    {
        return $method . ':' . $pattern;
    }

    public static function route(string $name, array $params = []): string
    {
        $pattern = self::patternForName($name);

        if ($pattern === null) {
            throw new AppException("Route '{$name}' not found");
        }

        foreach ($params as $key => $value) {
            $pattern = \str_replace(['{' . $key . '}', '{' . $key . ':*}'], (string) $value, $pattern);
        }

        return App::getInstance()->getBaseUrl() . \ltrim($pattern, '/');
    }

    /**
     * Look the name up in the current route file, then in every other one.
     */
    private static function patternForName(string $name): ?string
    {
        foreach (self::$handlers as $handler) {
            if (($handler['name'] ?? null) === $name) {
                return $handler['pattern'];
            }
        }

        try {
            return App::getInstance()?->getRouter()->patternForName($name);
        } catch (AppException) {
            return null; // Application not booted yet.
        }
    }

    public static function hasRoute(string $name): bool
    {
        return self::patternForName($name) !== null;
    }

    public static function hasHandlers(): bool
    {
        return !empty(self::$handlers);
    }

    private function validateMethod(): void
    {
        if (!self::$currentMethod) {
            throw new AppException('No method specified. Use Flow::GET(), Flow::POST(), etc.');
        }
    }

    private function resetState(): void
    {
        self::$currentMethod = null;
        self::$currentName   = null;
    }

    public static function clear(): void
    {
        self::$handlers      = [];
        self::$middlewares   = [];
        self::$patternCache  = [];
        self::$currentMethod = null;
        self::$currentName   = null;
        self::$currentFile   = null;
        self::$executed      = false;
    }

    public static function getRoutes(): array
    {
        return self::$handlers;
    }

    public static function getMiddlewares(): array
    {
        return self::$middlewares;
    }

    public static function getRoute(string $name): ?array
    {
        foreach (self::$handlers as $handler) {
            if (($handler['name'] ?? null) === $name) {
                return $handler;
            }
        }
        return null;
    }
}