<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Support;

/**
 * What the host application provides that the generated code depends on, detected once per run.
 */
final readonly class HostCapabilities
{
    /**
     * Guard drivers that authenticate API tokens, in order of preference: an app that
     * configured Passport chose it over the Sanctum that `install:api` installs by default.
     *
     * @var list<string>
     */
    private const array TOKEN_GUARD_DRIVERS = ['passport', 'sanctum'];

    /**
     * @param  string|null  $authGuard  The token guard the generated routes require, e.g. sanctum or api.
     */
    public function __construct(
        public ?string $authGuard,
        public bool $hasApiRoutes,
    ) {}

    /**
     * Detect the host's capabilities.
     *
     * @param  array<array-key, mixed>  $guards  The host's config('auth.guards').
     */
    public static function detect(array $guards, bool $hasApiRoutes): self
    {
        foreach (self::TOKEN_GUARD_DRIVERS as $driver) {
            foreach ($guards as $name => $guard) {
                if (is_string($name) && is_array($guard) && ($guard['driver'] ?? null) === $driver) {
                    return new self($name, $hasApiRoutes);
                }
            }
        }

        return new self(null, $hasApiRoutes);
    }
}
