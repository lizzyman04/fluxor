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
}
