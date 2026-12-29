<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Core\View;
use PHPUnit\Framework\TestCase;

class ViewRenderTest extends TestCase
{
    private string $dir;
    private string $previousPath;

    protected function setUp(): void
    {
        $this->previousPath = View::getViewsPath();
        $this->dir = \sys_get_temp_dir() . '/fluxor_views_' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir);
        foreach ([
            'layout' => '[<?= Fluxor\Core\View::yield("title", "none") ?>|<?= Fluxor\Core\View::yield("content") ?>|<?= Fluxor\Core\View::stack("js") ?>]',
            'page' => '<?php use Fluxor\Core\View; View::extend("layout"); View::section("title", "T"); View::push("js", "a.js"); View::section("content"); ?>Hi <?= View::e($name) ?><?php View::endSection();',
            'plain' => 'plain <?= $name ?> <?= $common ?? "" ?>',
            'outer' => '<?php Fluxor\Core\View::include("plain", ["name" => "inner"]); ?> / <?= $name ?>',
            'broken' => '<?php Fluxor\Core\View::section("content"); throw new RuntimeException("boom");',
        ] as $name => $content) {
            \file_put_contents("{$this->dir}/{$name}.php", $content);
        }
        View::clear();
        View::setViewsPath($this->dir);
    }

    protected function tearDown(): void
    {
        View::clear();
        if ($this->previousPath !== '') {
            View::setViewsPath($this->previousPath);
        }
        \array_map('unlink', \glob($this->dir . '/*'));
        \rmdir($this->dir);
    }

    public function testLayoutSectionsAndStacks(): void
    {
        $this->assertSame('[T|Hi &lt;b&gt;|a.js]', View::render('page', ['name' => '<b>']));
    }

    public function testRenderingTheSamePageTwiceGivesTheSameResult(): void
    {
        $first = View::render('page', ['name' => 'x']);

        $this->assertSame($first, View::render('page', ['name' => 'x']));
    }

    public function testSectionsDoNotLeakIntoTheNextPage(): void
    {
        View::render('page', ['name' => 'x']);
        \file_put_contents("{$this->dir}/untitled.php", '<?php Fluxor\Core\View::extend("layout"); ?>body');

        $this->assertSame('[none|body|]', View::render('untitled'));
    }

    public function testIncludeSharedDataAndLookup(): void
    {
        View::share('common', 'shared');

        try {
            $this->assertSame('plain inner shared / outer', View::render('outer', ['name' => 'outer']));
        } finally {
            View::share('common', null);
        }
        $this->assertTrue(View::exists('plain'));
        $this->assertFalse(View::exists('nope'));
        $this->assertFalse(View::exists('../' . \basename($this->dir) . '/plain'));
    }

    public function testAFailedSectionDoesNotBreakTheNextRender(): void
    {
        $level = \ob_get_level();
        $log = \ini_set('error_log', '/dev/null');
        try {
            // Throws or returns an error page, depending on the debug setting.
            View::render('broken');
        } catch (\Throwable) {
        } finally {
            \ini_set('error_log', (string) $log);
            $after = \ob_get_level();
            while (\ob_get_level() > $level) {
                \ob_end_clean();
            }
        }

        $this->assertSame($level, $after);
        $this->assertSame('[T|Hi x|a.js]', View::render('page', ['name' => 'x']));
    }
}
