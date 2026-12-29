<?php

namespace Fluxor\Core\Http;

use Fluxor\Core\App;
use Fluxor\Core\Http\Router\Dispatcher;
use Fluxor\Core\Http\Router\ErrorHandler;
use Fluxor\Core\Http\Router\RouteMethodExtractor;
use FileRouter\FileRouter;

class Router
{
    private string $basePath;
    private string $baseUrl;
    private array $middlewares = [];
    private FileRouter $fileRouter;
    private ErrorHandler $errorHandler;
    private ?Cors $cors = null;

    /** @var array<string,string>|null */
    private ?array $routeNames = null;

    public function __construct(string $basePath = '', string $baseUrl = '')
    {
        $this->basePath = $basePath;
        $this->baseUrl = $baseUrl;
    }

    public function setPaths(?string $routerPath = null, ?string $viewsPath = null, ?string $cacheDir = null): self
    {
        $routerPath ??= $this->basePath . '/app/router';
        $viewsPath ??= $this->basePath . '/src/Views';

        // Route matching is delegated to the standalone lizzyman04/file-router
        // package; Flow dispatch still happens in Dispatcher.
        $this->fileRouter = new FileRouter($routerPath, [
            'methodExtractor' => new RouteMethodExtractor(),
            'cacheDir' => $cacheDir,
        ]);

        $this->errorHandler = new ErrorHandler($routerPath, $viewsPath);

        return $this;
    }

    /**
     * Resolve a request to a route. Returns null for a 404, an array with
     * 'method_not_allowed' for a 405, or the route info for a match.
     */
    public function resolve(Request $request): ?array
    {
        $match = $this->fileRouter->match($request->method, $request->path);

        if ($match === null) {
            return null;
        }

        if ($match->isMethodNotAllowed()) {
            return [
                'method_not_allowed' => true,
                'allowed_methods' => $match->allowedMethods,
                'pattern' => $match->pattern,
            ];
        }

        return [
            'file' => $match->file,
            'params' => Request::decodeParams($match->params, $match->pattern),
            'router_path' => \dirname($match->file),
            'pattern' => $match->pattern,
            'method' => $match->method,
        ];
    }

    public function setCors(Cors $cors): void
    {
        $this->cors = $cors;
    }

    public function addMiddleware(string $name, callable $middleware): self
    {
        $this->middlewares[$name] = $middleware;
        return $this;
    }

    public function removeMiddleware(string $name): self
    {
        unset($this->middlewares[$name]);
        return $this;
    }

    public function dispatch(?Request $request = null): void
    {
        $request ??= Request::fromGlobals($this->baseUrl);

        $middlewareResponse = $this->runMiddlewares($request);
        if ($middlewareResponse !== null) {
            $middlewareResponse->send();
            return;
        }

        $routeInfo = $this->resolve($request);

        if ($routeInfo === null) {
            $this->errorHandler->handleNotFound($request)->send();
            return;
        }

        if (!empty($routeInfo['method_not_allowed'])) {
            $this->errorHandler->handleMethodNotAllowed($request, $routeInfo['allowed_methods'])->send();
            return;
        }

        $corsApplied = false;
        $applyCors = function () use ($request, $routeInfo, &$corsApplied): ?Response {
            if ($corsApplied || $this->cors === null) {
                return null;
            }
            $corsApplied = true;
            return $this->cors->apply($request, $routeInfo['pattern']);
        };

        // A route file calling Flow::cors() only registers its policy once it is
        // loaded, so CORS must wait for the include. Otherwise reject up front.
        if (!$this->declaresCors($request, $routeInfo['file'])) {
            $corsResponse = $applyCors();
            if ($corsResponse !== null) {
                $corsResponse->send();
                return;
            }
        }

        try {
            (new Dispatcher($request))->dispatch($routeInfo, $applyCors)->send();
        } catch (\Throwable $e) {
            // The file failed before its policy was applied: still emit headers.
            $applyCors();
            $this->errorHandler->handleError($e, $request, $routeInfo['router_path'])->send();
        }
    }

    /**
     * Answer a CORS preflight using the policy of the route it asks about.
     * The route file is loaded only if it declares Flow::cors(); its handler
     * never runs. Returns null when CORS does not apply.
     */
    public function preflight(Request $request): ?Response
    {
        if ($this->cors === null) {
            return null;
        }

        $method = $request->header('Access-Control-Request-Method');
        $routeInfo = null;

        if ($method !== null) {
            $target = clone $request;
            $target->method = \strtoupper($method);
            $routeInfo = $this->resolve($target);

            if (isset($routeInfo['file']) && $this->declaresCors($request, $routeInfo['file'])) {
                (new Dispatcher($target))->load($routeInfo);
            }
        }

        return $this->cors->apply($request, $routeInfo['pattern'] ?? null);
    }

    private function declaresCors(Request $request, string $file): bool
    {
        return $request->header('Origin') !== null
            && \str_contains((string) \file_get_contents($file), 'Flow::cors');
    }

    private function runMiddlewares(Request $request): ?Response
    {
        foreach ($this->middlewares as $middleware) {
            $result = $middleware($request);

            if ($result instanceof Response) {
                return $result;
            }

            if ($result === false) {
                return Response::error('Middleware blocked request', 403);
            }
        }

        return null;
    }

    /**
     * URL pattern of a route named in any route file, or null. Names are read
     * from source, so no other route file is executed.
     */
    public function patternForName(string $name): ?string
    {
        if ($this->routeNames === null) {
            $this->routeNames = [];
            foreach ($this->fileRouter->routeTable() as $route) {
                $source = (string) @\file_get_contents($route['file']);
                \preg_match_all('/->name\(\s*([\'"])(.+?)\1\s*\)/', $source, $matches);
                foreach ($matches[2] as $found) {
                    $this->routeNames[$found] ??= $route['pattern'];
                }
            }
        }

        return $this->routeNames[$name] ?? null;
    }

    public function clearCache(): void
    {
        if (isset($this->fileRouter)) {
            $this->fileRouter->clearCache();
        }
    }

    /**
     * Remove file-router's compiled route cache files from storage/cache.
     * Used by the `fluxor clear-router-cache` CLI command.
     */
    public static function clearRouterCache(): void
    {
        $app = App::getInstance();
        $storagePath = $app ? $app->getStoragePath() : \getcwd() . '/storage';
        $cacheDir = $storagePath . '/cache';

        foreach (\glob($cacheDir . '/file_router_*.php') ?: [] as $file) {
            @\unlink($file);
        }
    }

    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }
}