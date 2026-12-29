<?php

namespace Fluxor\Core\App;

use Fluxor\Core\Http\TrustedProxies;

class Environment
{
    private static bool $loaded = false;
    private static array $values = [];

    /** @var array<string,true> Keys that came from dotenv files. */
    private static array $fromFiles = [];

    public static function detectBasePath(?string $customPath = null): string
    {
        if ($customPath !== null) {
            return \rtrim($customPath, '/\\');
        }

        $paths = [
            \dirname($_SERVER['SCRIPT_FILENAME'] ?? ''),
            \getcwd(),
            __DIR__
        ];

        foreach ($paths as $path) {
            if ($path === false || $path === '') {
                continue;
            }

            $path = \rtrim($path, '/\\');

            if (file_exists("{$path}/composer.json") || is_dir("{$path}/vendor")) {
                return $path;
            }

            $current = $path;
            for ($i = 0; $i < 10; $i++) {
                if (file_exists("{$current}/composer.json") || is_dir("{$current}/vendor")) {
                    return $current;
                }
                $parent = \dirname($current);
                if ($parent === $current)
                    break;
                $current = $parent;
            }
        }

        return \rtrim(\getcwd(), '/\\');
    }

    /**
     * APP_URL when set; otherwise a guess from the request, whose Host header
     * is chosen by the client. Set APP_URL if links leave the page (emails).
     */
    public static function detectBaseUrl(): string
    {
        $configured = self::get('APP_URL');
        if (\is_string($configured) && $configured !== '') {
            return \rtrim($configured, '/') . '/';
        }

        if (PHP_SAPI === 'cli') {
            return '';
        }

        $protocol = self::trustedProxies()->isSecure($_SERVER) ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
        if (!\preg_match('/^(?:[a-z0-9._-]+|\[[0-9a-f:.]+\])(?::\d+)?$/iD', $host)) {
            $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
        }
        $baseDir = \dirname($_SERVER['SCRIPT_NAME'] ?? '');
        $baseDir = $baseDir === DIRECTORY_SEPARATOR ? '' : $baseDir;

        return \rtrim("{$protocol}://{$host}{$baseDir}", '/') . '/';
    }

    /**
     * Proxies listed in TRUSTED_PROXIES.
     */
    public static function trustedProxies(): TrustedProxies
    {
        return new TrustedProxies((string) self::get('TRUSTED_PROXIES', ''));
    }

    public static function loadEnvironment(string $basePath): void
    {
        if (self::$loaded) {
            return;
        }

        $basePath = \rtrim($basePath, '/\\');

        self::parseFile("{$basePath}/.env");
        self::parseFile("{$basePath}/.env.local");
        // Read APP_ENV only now: the files above may define it.
        self::parseFile("{$basePath}/.env." . self::get('APP_ENV', 'production'));

        self::$loaded = true;
    }

    /**
     * Whether the server, rather than a dotenv file, provided this variable.
     * HTTP_* is excluded because CGI exposes client headers under that prefix.
     */
    private static function isServerVariable(string $key): bool
    {
        return !isset(self::$fromFiles[$key])
            && !\str_starts_with($key, 'HTTP_')
            && \getenv($key) !== false;
    }

    private static function parseFile(string $file): void
    {
        if (!\is_file($file) || !\is_readable($file)) {
            return;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = \trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }

            $pos = \strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = \trim(\substr($line, 0, $pos));
            if ($key === '' || !\preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                continue;
            }

            if (self::isServerVariable($key)) {
                continue;
            }

            self::set($key, self::parseValue(\trim(\substr($line, $pos + 1))));
            self::$fromFiles[$key] = true;
        }
    }

    private static function parseValue(string $value): mixed
    {
        $len = \strlen($value);

        if ($len === 0) {
            return '';
        }

        if (
            ($value[0] === '"' && $value[$len - 1] === '"') ||
            ($value[0] === "'" && $value[$len - 1] === "'")
        ) {
            $value = \substr($value, 1, -1);
        }

        $value = \preg_replace_callback('/\${([a-zA-Z_][a-zA-Z0-9_]*)}/', function ($matches) {
            return (string) self::get($matches[1], '');
        }, $value);

        $lower = \strtolower($value);
        if ($lower === 'true')
            return true;
        if ($lower === 'false')
            return false;
        if ($lower === 'null')
            return null;
        // Cast only when lossless, so "007" or "1.50" keep their exact text.
        if (\is_numeric($value) && (string) ($value + 0) === $value)
            return $value + 0;

        return $value;
    }

    public static function get(string $key, $default = null): mixed
    {
        if (\array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }

        $value = \getenv($key);
        if ($value !== false) {
            $parsed = self::parseValue($value);
            self::$values[$key] = $parsed;
            return $parsed;
        }

        return $default;
    }

    public static function set(string $key, $value): void
    {
        self::$values[$key] = $value;
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;

        if (\is_bool($value)) {
            \putenv("$key=" . ($value ? 'true' : 'false'));
        } elseif ($value === null) {
            \putenv("$key=");
        } else {
            \putenv("$key=" . (string) $value);
        }
    }

    public static function has(string $key): bool
    {
        return \array_key_exists($key, self::$values) ||
            \getenv($key) !== false ||
            \array_key_exists($key, $_ENV) ||
            \array_key_exists($key, $_SERVER);
    }

    public static function required(string $key): mixed
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            throw new \RuntimeException("Required environment variable '{$key}' is not set");
        }
        return $value;
    }

    public static function configureRuntime(string $environment, bool $debug): void
    {
        if ($debug) {
            error_reporting(E_ALL);
            \ini_set('display_errors', '1');
            \ini_set('display_startup_errors', '1');
        } else {
            error_reporting(E_ALL & ~E_DEPRECATED);
            \ini_set('display_errors', '0');
            \ini_set('display_startup_errors', '0');
        }

        \ini_set('log_errors', '1');

        $timezone = self::get('APP_TIMEZONE', 'UTC');
        \date_default_timezone_set($timezone);

        if ($environment === 'production') {
            \ini_set('expose_php', '0');
            \ini_set('session.cookie_httponly', '1');
            \ini_set('session.cookie_secure', '1');
        }
    }
}
