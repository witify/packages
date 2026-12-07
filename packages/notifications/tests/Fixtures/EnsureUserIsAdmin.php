<?php

namespace Witify\Notifications\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stands for the role middleware an application puts in notifications.routes.admin_middleware.
 */
class EnsureUserIsAdmin
{
    public const ADMIN_EMAIL = 'admin@example.com';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->email === self::ADMIN_EMAIL, 403);

        return $next($request);
    }
}
