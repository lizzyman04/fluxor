<?php

namespace Fluxor\Core\Http\Router;

use FileRouter\MethodExtractor;
use Fluxor\Core\Routing\Flow;

/**
 * Reads the HTTP methods a Fluxor route file serves from its Flow calls.
 *
 * - Flow::any() and lowercase verbs are recognised, as Flow itself accepts them.
 * - GET routes also answer HEAD.
 * - Error handlers (not-found.php, 404.php...) are not routes, unless they
 *   declare Flow handlers of their own.
 */
final class RouteMethodExtractor implements MethodExtractor
{
    private const STANDARD_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public function extract(string $file): array
    {
        $source = (string) @\file_get_contents($file);
        \preg_match_all('/Flow::([a-z]+)\s*\(/i', $source, $matches);

        $methods = [];
        foreach ($matches[1] as $call) {
            $method = \strtoupper($call);
            if ($method === 'ANY') {
                return self::STANDARD_METHODS;
            }
            // Other lowercase names are Flow helpers such as use() and cors();
            // uppercase ones may be custom verbs.
            if ($call === $method || \in_array($method, self::STANDARD_METHODS, true)) {
                $methods[] = $method;
            }
        }

        if ($methods === []) {
            if ($this->isErrorHandler($file)) {
                return [];
            }
            $methods = ['GET'];
        }

        if (\in_array('GET', $methods, true)) {
            $methods[] = 'HEAD';
        }

        return \array_values(\array_unique($methods));
    }

    private function isErrorHandler(string $file): bool
    {
        $name = \basename($file, '.php');

        return isset(Flow::ERROR_TYPE_MAP[$name])
            || \in_array($name, \array_map('strval', Flow::ERROR_TYPE_MAP), true);
    }
}
