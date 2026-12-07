<?php

namespace Witify\Notifications\Policies;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Who may open the notification previews and edit the notification texts.
 *
 * The previews may render real records and the editor rewrites the emails of
 * the application, so nobody is allowed until the application grants access:
 *
 *     Gate::define('viewNotificationPreviews', fn (User $user): bool => $user->isAdmin());
 *
 * An application can also restrict the admin routes with its own middleware in
 * `notifications.routes.admin_middleware`, e.g. `['web', 'auth', 'role:admin']`.
 */
final class NotificationPreviewGate
{
    public const ABILITY = 'viewNotificationPreviews';

    public const MIDDLEWARE = 'can:' . self::ABILITY;

    /**
     * Middleware that only authenticate. A list made of them alone lets every
     * logged-in account in, so it never counts as a grant.
     */
    private const AUTHENTICATION_MIDDLEWARE = ['web', 'api', 'auth', 'auth.session', 'verified'];

    /**
     * Denies the ability until the application defines it. The package boots
     * before the application providers, whose Gate::define() replaces this one.
     */
    public static function defineDefault(): void
    {
        if (Gate::has(self::ABILITY)) {
            return;
        }

        Gate::define(self::ABILITY, fn (mixed $user = null): bool => false);
    }

    /**
     * The middleware of the admin routes: `notifications.routes.admin_middleware`,
     * plus the ability check when that list only authenticates.
     *
     * @return list<string>
     */
    public static function adminMiddleware(): array
    {
        $middleware = array_values(array_map(
            fn (mixed $entry): string => (string) $entry,
            (array) config('notifications.routes.admin_middleware'),
        ));

        if (self::onlyAuthenticates($middleware)) {
            $middleware[] = self::MIDDLEWARE;
        }

        return $middleware;
    }

    /**
     * @param  list<string>  $middleware
     */
    private static function onlyAuthenticates(array $middleware): bool
    {
        foreach ($middleware as $entry) {
            if (! in_array($entry, self::AUTHENTICATION_MIDDLEWARE, true) && ! Str::startsWith($entry, 'auth:')) {
                return false;
            }
        }

        return true;
    }
}
