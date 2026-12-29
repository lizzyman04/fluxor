<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Core\App\Environment;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Environment keeps static state and calls putenv(), hence separate processes.
 */
#[RunTestsInSeparateProcesses]
class EnvironmentTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/fluxor_env_' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (['.env', '.env.local', '.env.staging'] as $file) {
            @\unlink("{$this->dir}/{$file}");
        }
        \rmdir($this->dir);
    }

    public function testServerVariablesWinOverFiles(): void
    {
        \putenv('FLUXOR_T_A=server');
        \file_put_contents("{$this->dir}/.env", "FLUXOR_T_A=file\nFLUXOR_T_B=file\n");
        \file_put_contents("{$this->dir}/.env.local", "FLUXOR_T_A=local\nFLUXOR_T_B=local\n");

        Environment::loadEnvironment($this->dir);

        $this->assertSame('server', Environment::get('FLUXOR_T_A'));
        $this->assertSame('local', Environment::get('FLUXOR_T_B'));
    }

    public function testAppEnvFromFileSelectsTheEnvironmentFile(): void
    {
        \putenv('APP_ENV');
        \file_put_contents("{$this->dir}/.env", "APP_ENV=staging\nFLUXOR_T_C=base\n");
        \file_put_contents("{$this->dir}/.env.staging", "FLUXOR_T_C=staging\n");

        Environment::loadEnvironment($this->dir);

        $this->assertSame('staging', Environment::get('FLUXOR_T_C'));
    }

    public function testNumbersAreCastOnlyWhenLossless(): void
    {
        \file_put_contents(
            "{$this->dir}/.env",
            "FLUXOR_T_D=8000\nFLUXOR_T_E=007\nFLUXOR_T_F=1.50\nFLUXOR_T_G=1.5\nFLUXOR_T_H=1e5\n"
        );

        Environment::loadEnvironment($this->dir);

        $this->assertSame(8000, Environment::get('FLUXOR_T_D'));
        $this->assertSame('007', Environment::get('FLUXOR_T_E'));
        $this->assertSame('1.50', Environment::get('FLUXOR_T_F'));
        $this->assertSame(1.5, Environment::get('FLUXOR_T_G'));
        $this->assertSame('1e5', Environment::get('FLUXOR_T_H'));
    }
}
