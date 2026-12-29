<?php

namespace Fluxor\Tests\Functional;

class RoutingTest extends HttpTestCase
{
    public function testHeadIsServedByGet(): void
    {
        $response = $this->request('HEAD', '/items/3');

        $this->assertSame(200, $response['status']);
        $this->assertSame('', $response['body']);
        $this->assertSame(405, $this->request('HEAD', '/echo')['status']);
    }

    public function testRenderedMethodFieldOverridesPost(): void
    {
        $this->assertSame(1, \preg_match('/name="([^"]+)" value="([^"]+)"/', $this->request('GET', '/spoof')['body'], $m));

        $this->assertSame('put', $this->request('POST', '/spoof', [], "{$m[1]}={$m[2]}")['body']);
        $this->assertSame('post', $this->request('POST', '/spoof', [], '_method=GET')['body']);
        $this->assertSame('post', $this->request('POST', '/spoof', [], '_method[]=PUT')['body']);
        $this->assertStringContainsString('_method', $this->request('GET', '/spoof?_method=PUT')['body']);
    }

    public function testLowercaseAnyServesEveryMethod(): void
    {
        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $this->assertSame('any ' . $method, $this->request($method, '/any')['body']);
        }
    }

    public function testNamesAndHelpersResolveAcrossFiles(): void
    {
        $this->assertSame([
            'item' => self::$base . '/items/7',
            'known' => true,
            'unknown' => false,
            'helpers' => 'OK',
        ], \json_decode($this->request('GET', '/links')['body'], true));
    }

    public function testErrorHandlerFileIsNotARoute(): void
    {
        foreach (['/not-found', '/missing'] as $path) {
            $response = $this->request('GET', $path);
            $this->assertSame(404, $response['status']);
            $this->assertSame('custom not found', $response['body']);
        }
    }

    public function testForwardedHeadersAreIgnoredByDefault(): void
    {
        $client = \json_decode($this->request('GET', '/client', [
            'X-Forwarded-For: 9.9.9.9',
            'X-Forwarded-Proto: https',
        ])['body'], true);

        $this->assertSame(['ip' => '127.0.0.1', 'secure' => false, 'url' => self::$base . '/x'], $client);
    }

    public function testRouteParametersAreDecoded(): void
    {
        $this->assertSame('item joão x', $this->request('GET', '/items/jo%C3%A3o%20x')['body']);
        $this->assertSame('item ..%2Fx', $this->request('GET', '/items/..%2Fx')['body']);
        $this->assertSame(
            ['path' => 'a/b c'],
            \json_decode($this->request('GET', '/tree/a/b%20c')['body'], true)
        );
    }

    public function testUrlencodedBodiesOfOtherMethodsAreParsed(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $response = $this->request($method, '/form', [], 'a=1&b[]=2');
            $this->assertSame(['a' => '1', 'b' => ['2']], \json_decode($response['body'], true), $method);
        }
    }

    public function testMultipartPutIsParsedWhenPhpSupportsIt(): void
    {
        if (!\function_exists('request_parse_body')) {
            $this->markTestSkipped('Needs PHP 8.4');
        }

        $body = "--X\r\nContent-Disposition: form-data; name=\"a\"\r\n\r\n1\r\n--X--\r\n";
        $response = $this->request('PUT', '/form', ['Content-Type: multipart/form-data; boundary=X'], $body);

        $this->assertSame(['a' => '1'], \json_decode($response['body'], true));
    }
}
