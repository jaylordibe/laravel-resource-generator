<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Tests\Unit;

use JayLordIbe\LaravelResourceGenerator\Support\HostCapabilities;
use PHPUnit\Framework\TestCase;

class HostCapabilitiesTest extends TestCase
{
    private const array WEB = ['web' => ['driver' => 'session', 'provider' => 'users']];

    public function test_a_sanctum_guard_is_detected(): void
    {
        $host = HostCapabilities::detect([...self::WEB, 'sanctum' => ['driver' => 'sanctum', 'provider' => null]], true);

        $this->assertSame('sanctum', $host->authGuard);
        $this->assertTrue($host->hasApiRoutes);
    }

    public function test_a_passport_guard_is_detected_by_its_driver_under_any_name(): void
    {
        $this->assertSame('api', HostCapabilities::detect([...self::WEB, 'api' => ['driver' => 'passport', 'provider' => 'users']], true)->authGuard);
        $this->assertSame('token', HostCapabilities::detect([...self::WEB, 'token' => ['driver' => 'passport']], true)->authGuard);
    }

    public function test_passport_is_preferred_when_both_guards_exist(): void
    {
        $host = HostCapabilities::detect([...self::WEB, 'sanctum' => ['driver' => 'sanctum'], 'api' => ['driver' => 'passport']], true);

        $this->assertSame('api', $host->authGuard);
    }

    public function test_a_host_with_only_session_guards_has_no_token_guard(): void
    {
        $this->assertNull(HostCapabilities::detect(self::WEB, true)->authGuard);
        $this->assertNull(HostCapabilities::detect([], true)->authGuard);
        $this->assertNull(HostCapabilities::detect(['broken' => 'passport', 0 => ['driver' => 'sanctum']], true)->authGuard);
    }

    public function test_missing_api_routes_are_reported(): void
    {
        $this->assertFalse(HostCapabilities::detect([], false)->hasApiRoutes);
    }
}
