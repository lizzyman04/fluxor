<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Core\App;
use Fluxor\Core\View;
use Fluxor\Exceptions\AppException;
use PHPUnit\Framework\TestCase;

class ViewTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new App(\sys_get_temp_dir(), true);
        $app->setConfig([
            'router_path' => __DIR__ . '/../fixtures/router',
            'views_path' => __DIR__ . '/../fixtures/views',
            'debug' => true,
            'environment' => 'development',
        ])->boot();
        View::clear();
    }

    protected function tearDown(): void
    {
        View::clear();
    }

    public function testViewIsWrappedByItsLayoutAndEscaped(): void
    {
        $this->assertSame(
            '<title>T</title><main>Hi &lt;b&gt;</main><b>',
            View::render('page', ['name' => '<b>'])
        );
    }

    public function testFailingViewDiscardsOutputAndRestoresBuffers(): void
    {
        $level = \ob_get_level();

        try {
            View::render('broken');
            $this->fail('Expected an exception');
        } catch (AppException $e) {
            $this->assertStringContainsString('broken', $e->getMessage());
        }

        $this->assertSame($level, \ob_get_level());
    }
}
