<?php

namespace Witify\Devops;

use Closure;

/**
 * The integrations an application adds to, or removes from, those the package
 * detects (Actions\GetIntegrationsAction). Call it from a service provider:
 *
 *     Integrations::register('stripe', 'Stripe', fn (): bool => filled(config('services.stripe.secret')), 'STRIPE_SECRET');
 *     Integrations::forget('realtime');
 *
 * The callback runs when the console is rendered, so it reads the configuration
 * at run time and a cached configuration answers the same.
 */
final class Integrations
{
    /** @var array<string, array{label: string, configured: Closure, hint: ?string}> */
    private static array $registered = [];

    /** @var array<string, true> */
    private static array $forgotten = [];

    /**
     * Adds an integration, or replaces a detected one of the same key.
     *
     * @param  Closure(): bool  $configured
     */
    public static function register(string $key, string $label, Closure $configured, ?string $hint = null): void
    {
        unset(self::$forgotten[$key]);

        self::$registered[$key] = ['label' => $label, 'configured' => $configured, 'hint' => $hint];
    }

    /** Hides an integration, detected or registered. */
    public static function forget(string $key): void
    {
        unset(self::$registered[$key]);

        self::$forgotten[$key] = true;
    }

    /**
     * @return array<string, array{label: string, configured: Closure, hint: ?string}>
     */
    public static function registered(): array
    {
        return self::$registered;
    }

    public static function isForgotten(string $key): bool
    {
        return isset(self::$forgotten[$key]);
    }

    /** Back to the detected integrations alone: for the tests. */
    public static function flush(): void
    {
        self::$registered = [];
        self::$forgotten = [];
    }
}
