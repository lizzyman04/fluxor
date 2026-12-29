<?php

namespace Fluxor\Tests\Functional;

use PHPUnit\Framework\TestCase;

/**
 * Runs the fixture app under PHP's built-in server, so headers, sessions and
 * php://input behave as they do in a real request.
 */
abstract class HttpTestCase extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $tmp;
    protected static string $base;

    /** @return array<string,string> */
    protected static function environment(): array
    {
        return ['APP_ENV' => 'production', 'APP_DEBUG' => 'false'];
    }

    public static function setUpBeforeClass(): void
    {
        self::$tmp = \sys_get_temp_dir() . '/fluxor_http_' . \bin2hex(\random_bytes(6));
        \mkdir(self::$tmp);

        $socket = \stream_socket_server('tcp://127.0.0.1:0');
        $address = \stream_socket_get_name($socket, false);
        \fclose($socket);

        $public = \dirname(__DIR__) . '/fixtures/app/public';
        self::$server = \proc_open(
            [
                PHP_BINARY,
                '-d', 'session.save_path=' . self::$tmp,
                '-d', 'error_log=' . self::$tmp . '/error.log',
                '-S', $address, '-t', $public, $public . '/index.php',
            ],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', self::$tmp . '/server.log', 'w']],
            $pipes,
            null,
            [...\getenv(), 'DISABLE_FLUXOR_CACHE' => 'true', ...static::environment()]
        );
        self::$base = 'http://' . $address;

        for ($i = 0; $i < 100; $i++) {
            $connection = @\stream_socket_client('tcp://' . $address, $code, $message, 0.1);
            if ($connection !== false) {
                \fclose($connection);
                return;
            }
            \usleep(20000);
        }
        self::fail('Test server did not start: ' . self::$tmp);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            \proc_terminate(self::$server);
            \proc_close(self::$server);
            self::$server = null;
        }
        \array_map('unlink', \glob(self::$tmp . '/*') ?: []);
        \rmdir(self::$tmp);
    }

    protected static function errorLog(): string
    {
        return (string) @\file_get_contents(self::$tmp . '/error.log');
    }

    /**
     * @param string[] $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    protected function request(string $method, string $path, array $headers = [], ?string $body = null): array
    {
        $received = [];
        $ch = \curl_init(self::$base . $path);
        \curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$received): int {
                $parts = \explode(':', $line, 2);
                if (isset($parts[1])) {
                    $received[\strtolower($parts[0])] = \trim($parts[1]);
                }
                return \strlen($line);
            },
        ]);
        if ($body !== null) {
            \curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $content = \curl_exec($ch);
        $this->assertIsString($content, \curl_error($ch));

        return ['status' => \curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => $received, 'body' => $content];
    }
}
