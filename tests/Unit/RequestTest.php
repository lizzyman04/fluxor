<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Core\Http\Request;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    private function request(array $attributes = []): Request
    {
        return new Request($attributes + [
            'method' => 'POST', 'path' => '/users/5/edit', 'query' => [], 'body' => [], 'json' => [], 'headers' => [],
        ]);
    }

    public function testInputSelection(): void
    {
        $request = $this->request([
            'query' => ['q' => '1', 'same' => 'query'],
            'body' => ['b' => '0', 'same' => 'body', 'empty' => ''],
            'json' => ['j' => [1]],
        ]);

        $this->assertSame('body', $request->input('same'));
        $this->assertSame('body', $request->same);
        $this->assertSame('d', $request->input('none', 'd'));
        $this->assertSame(['q' => '1', 'j' => [1]], $request->only(['q', 'j', 'none']));
        $this->assertSame(['j' => [1]], $request->except(['q', 'b', 'same', 'empty']));
        $this->assertTrue($request->filled('b'));
        $this->assertFalse($request->filled('empty'));
        $this->assertTrue($request->has('empty'));
        $this->assertTrue($request->missing('none'));
        $this->assertFalse(isset($request->none));
    }

    public function testContentNegotiation(): void
    {
        $browser = $this->request(['headers' => ['Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8']]);
        $this->assertTrue($browser->expectsHtml());
        $this->assertFalse($browser->wantsJson());

        $weighted = $this->request(['headers' => ['ACCEPT' => 'application/json;q=0.9, text/plain;q=0.1']]);
        $this->assertTrue($weighted->wantsJson());
        $this->assertFalse($weighted->expectsHtml());

        $body = $this->request(['headers' => ['content-Type' => 'application/json; charset=utf-8']]);
        $this->assertTrue($body->isJson());
        $this->assertTrue($this->request()->expectsHtml());
    }

    public function testBearerToken(): void
    {
        $this->assertSame('abc', $this->request(['headers' => ['AUTHORIZATION' => 'Bearer abc']])->bearerToken());
        $this->assertSame('abc', $this->request(['headers' => ['Authorization' => 'bearer abc']])->bearerToken());
        $this->assertNull($this->request(['headers' => ['Authorization' => 'Basic abc']])->bearerToken());
        $this->assertNull($this->request()->bearerToken());
    }

    public function testPathMethodAndAttributes(): void
    {
        $request = $this->request();

        $this->assertTrue($request->is('/users/{id}/edit'));
        $this->assertFalse($request->is('/users/{id}'));
        $this->assertTrue($request->isMethod('post'));
        $request->setAttribute('a', 0);
        $this->assertTrue($request->hasAttribute('a'));
        $this->assertSame(0, $request->getAttribute('a', 1));
        $this->assertSame(1, $request->getAttribute('b', 1));
    }
}
