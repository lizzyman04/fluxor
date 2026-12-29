<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Core\Http\TrustedProxies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TrustedProxiesTest extends TestCase
{
    #[DataProvider('clients')]
    public function testClientIp(string $proxies, string $peer, string $forwarded, string $expected): void
    {
        $server = ['REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => $forwarded];

        $this->assertSame($expected, (new TrustedProxies($proxies))->clientIp($server));
    }

    public static function clients(): array
    {
        return [
            'untrusted peer' => ['10.0.0.1', '8.8.8.8', '1.1.1.1', '8.8.8.8'],
            'nothing configured' => ['', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'spoofed prefix ignored' => ['10.0.0.1', '10.0.0.1', '1.1.1.1, 2.2.2.2', '2.2.2.2'],
            'chain of proxies' => ['10.0.0.0/8', '10.0.0.1', '1.1.1.1, 10.9.9.9', '1.1.1.1'],
            'any peer' => ['*', '8.8.8.8', '1.1.1.1, 2.2.2.2', '2.2.2.2'],
            'invalid header' => ['10.0.0.1', '10.0.0.1', 'garbage', '10.0.0.1'],
            'partial byte range' => ['172.16.0.0/12', '172.31.0.1', '1.1.1.1', '1.1.1.1'],
            'outside partial range' => ['172.16.0.0/12', '172.32.0.1', '1.1.1.1', '172.32.0.1'],
            'malformed range' => ['10.0.0.0/x', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'empty prefix' => ['10.0.0.0/', '9.0.0.1', '1.1.1.1', '9.0.0.1'],
            'ipv6 range' => ['fd00::/8', 'fd12::1', '2001:db8::1', '2001:db8::1'],
        ];
    }

    public function testSchemeIsTakenOnlyFromTrustedPeers(): void
    {
        $proxies = new TrustedProxies('10.0.0.1');
        $server = ['HTTP_X_FORWARDED_PROTO' => 'https'];

        $this->assertTrue($proxies->isSecure($server + ['REMOTE_ADDR' => '10.0.0.1']));
        $this->assertFalse($proxies->isSecure($server + ['REMOTE_ADDR' => '8.8.8.8']));
        $this->assertTrue($proxies->isSecure(['REMOTE_ADDR' => '8.8.8.8', 'HTTPS' => 'on']));
    }
}
