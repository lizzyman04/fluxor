<?php

namespace Fluxor\Tests\Functional;

use Fluxor\Core\Http\Fetch;
use Fluxor\Core\Http\Response;
use Fluxor\Exceptions\HttpException;

class FetchTest extends HttpTestCase
{
    public function testHeadReturnsWithoutWaitingForABody(): void
    {
        $response = Fetch::head(self::$base . '/client')->timeout(2)->send();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('', $response->getBodyContent());
    }

    public function testQueryFormAndStatus(): void
    {
        $fetch = Fetch::put(self::$base . '/form?a=1')->query(['b' => 'x y'])->form(['c' => 'é&=']);

        $this->assertEquals(['a' => '1', 'b' => 'x y', 'c' => 'é&='], $fetch->getJson());
        $this->assertTrue($fetch->isOk());
        $this->assertSame(200, $fetch->getStatusCode());

        $missing = Fetch::get(self::$base . '/nope');
        $missing->send();
        $this->assertFalse($missing->isOk());
    }

    public function testHeadersDescribeTheFinalResponseAfterARedirect(): void
    {
        $fetch = Fetch::get(self::$base . '/redirect-echo');

        $this->assertStringContainsString('"ip"', $fetch->getText());
        $this->assertArrayNotHasKey('X-Hop', $fetch->getResponseHeaders());
        $this->assertArrayNotHasKey('Location', $fetch->getResponseHeaders());
    }

    public function testMultipartUpload(): void
    {
        $path = \tempnam(\sys_get_temp_dir(), 'fetch');
        \file_put_contents($path, "line\r\n--data");

        try {
            $result = Fetch::post(self::$base . '/upload')
                ->multipart(['a"b' => 'v'], ['doc' => ['path' => $path, 'filename' => 'a "b".txt', 'mime' => 'text/plain']])
                ->getJson();
        } finally {
            \unlink($path);
        }

        // Quotes are percent-encoded, as browsers do.
        $this->assertSame(['a%22b' => 'v'], $result['fields']);
        $this->assertSame(['doc' => ['a %22b%22.txt', 'text/plain', "line\r\n--data"]], $result['files']);
    }

    public function testMissingUploadIsRejectedWithoutWarnings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Fetch::post(self::$base)->multipart([], ['doc' => ['path' => '/does/not/exist']]);
    }

    public function testConnectionErrors(): void
    {
        $fallback = Fetch::get('http://127.0.0.1:1')
            ->onError(fn($fetch, string $message, int $code) => new Response("handled {$code}", 503))
            ->send();
        $this->assertSame('handled 7', $fallback->getBodyContent());

        $this->expectException(HttpException::class);
        Fetch::get('http://127.0.0.1:1')->send();
    }
}
