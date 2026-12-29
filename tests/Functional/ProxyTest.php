<?php

namespace Fluxor\Tests\Functional;

class ProxyTest extends HttpTestCase
{
    private const FORWARDED = [
        'Host: evil.example',
        'X-Forwarded-For: 6.6.6.6, 9.9.9.9, 10.1.2.3',
        'X-Forwarded-Proto: https',
    ];

    protected static function environment(): array
    {
        return [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://app.example',
            'TRUSTED_PROXIES' => '127.0.0.1, 10.0.0.0/8',
        ];
    }

    public function testTrustedProxyReportsClientAndConfiguredUrlIsUsed(): void
    {
        $this->assertSame(
            ['ip' => '9.9.9.9', 'secure' => true, 'url' => 'https://app.example/x'],
            \json_decode($this->request('GET', '/client', self::FORWARDED)['body'], true)
        );
    }
}
