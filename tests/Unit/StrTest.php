<?php

namespace Fluxor\Tests\Unit;

use Fluxor\Helpers\Str;
use PHPUnit\Framework\TestCase;

class StrTest extends TestCase
{
    public function testCaseConversions(): void
    {
        $this->assertSame('JOÃO', (string) Str::of('joão')->upper());
        $this->assertSame('joão', (string) Str::of('JOÃO')->lower());
        $this->assertSame('userProfileId', (string) Str::of('user_profile-id')->camel());
        $this->assertSame('UserProfileId', (string) Str::of('user_profile-id')->studly());
        $this->assertSame('user_profile_id', (string) Str::of('UserProfileId')->snake());
        $this->assertSame('user-profile', (string) Str::of('user profile')->snake('-'));
    }

    public function testInspectionAndLimits(): void
    {
        $this->assertTrue(Str::of('hello')->startsWith('he'));
        $this->assertTrue(Str::of('hello')->endsWith('lo'));
        $this->assertFalse(Str::of('hello')->contains('x'));
        $this->assertSame('olá...', Str::of('olá mundo')->limit(4)->toString());
        $this->assertSame('olá', Str::of('olá')->limit(3)->toString());
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{40}$/', Str::random(40));
    }
}
