<?php

namespace Fluxor\Tests\Functional;

class ErrorHandlingTest extends HttpTestCase
{
    protected static function environment(): array
    {
        return ['APP_ENV' => 'development', 'APP_DEBUG' => 'true'];
    }

    public function testDebugDetailsFollowTheRequestedFormat(): void
    {
        $html = $this->request('GET', '/boom', ['Accept: text/html']);
        $this->assertSame(500, $html['status']);
        $this->assertStringStartsWith('text/html', $html['headers']['content-type']);
        $this->assertStringContainsString('boom-marker', $html['body']);

        $json = $this->request('GET', '/boom', ['Accept: application/json']);
        $this->assertSame('boom-marker', \json_decode($json['body'], true)['message']);
    }

    public function testAbortKeepsItsMessageForJsonClients(): void
    {
        $response = $this->request('GET', '/abort', ['Accept: application/json']);

        $this->assertSame(400, $response['status']);
        $this->assertSame('bad <script>', \json_decode($response['body'], true)['message']);
    }

    public function testNearestErrorHandlerIsUsedAndStringsKeepTheStatus(): void
    {
        $response = $this->request('GET', '/section/conflict-demo');

        $this->assertSame(409, $response['status']);
        $this->assertSame('section conflict', $response['body']);
    }
}
