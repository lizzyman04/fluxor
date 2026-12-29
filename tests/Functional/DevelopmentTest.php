<?php

namespace Fluxor\Tests\Functional;

class DevelopmentTest extends HttpTestCase
{
    protected static function environment(): array
    {
        return ['APP_ENV' => 'development', 'APP_DEBUG' => 'false'];
    }

    public function testTraceStaysHiddenWithoutDebug(): void
    {
        $response = $this->request('GET', '/boom');

        $this->assertSame(500, $response['status']);
        $this->assertStringNotContainsString('boom-marker', $response['body']);
    }
}
