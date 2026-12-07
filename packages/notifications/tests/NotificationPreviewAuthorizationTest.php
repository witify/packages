<?php

namespace Witify\Notifications\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Witify\Notifications\Actions\GetUserNotificationsAction;
use Witify\Notifications\Herald\Herald;
use Witify\Notifications\Models\NotificationMessage;
use Witify\Notifications\Policies\NotificationPreviewGate;
use Witify\Notifications\Tests\Fixtures\BuilderHeraldNotification;
use Witify\Notifications\Tests\Fixtures\EnsureUserIsAdmin;
use Witify\Notifications\Tests\Fixtures\User;

final class NotificationPreviewAuthorizationTest extends TestCase
{
    private const ADMIN_ONLY_MIDDLEWARE = 'admin-only';

    protected function setUp(): void
    {
        parent::setUp();

        Herald::register(['builder' => BuilderHeraldNotification::class]);
    }

    public function test_a_guest_cannot_use_the_admin_routes(): void
    {
        foreach ($this->adminRequests() as $route => $request) {
            $request()->assertUnauthorized();
        }
    }

    public function test_a_logged_in_user_is_denied_by_default(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ($this->adminRequests() as $route => $request) {
            $this->assertSame(403, $request()->status(), $route);
        }

        $this->assertSame(0, NotificationMessage::query()->count());
    }

    public function test_the_application_grants_access_with_the_gate(): void
    {
        Gate::define(NotificationPreviewGate::ABILITY, fn (User $user): bool => $user->email === EnsureUserIsAdmin::ADMIN_EMAIL);

        $this->actingAs(User::factory()->create());

        foreach ($this->adminRequests() as $route => $request) {
            $this->assertSame(403, $request()->status(), $route);
        }

        $this->actingAs(User::factory()->create(['email' => EnsureUserIsAdmin::ADMIN_EMAIL]));

        $this->assertAllowed();
    }

    #[DefineEnvironment('useLegacyAdminMiddleware')]
    public function test_a_middleware_list_that_only_authenticates_still_checks_the_gate(): void
    {
        $this->assertContains(NotificationPreviewGate::MIDDLEWARE, NotificationPreviewGate::adminMiddleware());

        $this->actingAs(User::factory()->create());

        foreach ($this->adminRequests() as $route => $request) {
            $this->assertSame(403, $request()->status(), $route);
        }

        Gate::define(NotificationPreviewGate::ABILITY, fn (User $user): bool => true);

        $this->assertAllowed();
    }

    #[DefineEnvironment('useApplicationAdminMiddleware')]
    public function test_the_application_grants_access_with_its_own_admin_middleware(): void
    {
        $this->assertNotContains(NotificationPreviewGate::MIDDLEWARE, NotificationPreviewGate::adminMiddleware());

        $this->actingAs(User::factory()->create());

        foreach ($this->adminRequests() as $route => $request) {
            $this->assertSame(403, $request()->status(), $route);
        }

        $this->actingAs(User::factory()->create(['email' => EnsureUserIsAdmin::ADMIN_EMAIL]));

        $this->assertAllowed();
    }

    /**
     * @param  Application  $app
     */
    protected function useLegacyAdminMiddleware($app): void
    {
        $app['config']->set('notifications.routes.admin_middleware', ['web', 'auth']);
    }

    /**
     * @param  Application  $app
     */
    protected function useApplicationAdminMiddleware($app): void
    {
        $app['router']->aliasMiddleware(self::ADMIN_ONLY_MIDDLEWARE, EnsureUserIsAdmin::class);
        $app['config']->set('notifications.routes.admin_middleware', ['web', 'auth', self::ADMIN_ONLY_MIDDLEWARE]);
    }

    private function assertAllowed(): void
    {
        $this->getJson(route('api.herald_notifications.index'))->assertOk();

        $this->postJson(route('api.herald_notifications.show', [
            'notification_class' => BuilderHeraldNotification::class,
        ]))->assertOk();

        $this->patchJson(route('api.notification_messages.update.batch'), [
            'notification_messages' => [$this->customizedMessage()],
        ])->assertOk();

        $this->assertSame(1, NotificationMessage::query()->count());

        $this->deleteJson(route('api.notification_messages.destroy'), [
            'notification_class' => BuilderHeraldNotification::class,
        ])->assertOk();

        $this->assertSame(0, NotificationMessage::query()->count());
    }

    /**
     * The four admin routes, each with a request that would succeed once authorized.
     *
     * @return array<string, callable(): TestResponse<JsonResponse>>
     */
    private function adminRequests(): array
    {
        return [
            'herald_notifications.index' => fn (): TestResponse => $this->getJson(route('api.herald_notifications.index')),
            'herald_notifications.show' => fn (): TestResponse => $this->postJson(route('api.herald_notifications.show', [
                'notification_class' => BuilderHeraldNotification::class,
            ])),
            'notification_messages.update.batch' => fn (): TestResponse => $this->patchJson(route('api.notification_messages.update.batch'), [
                'notification_messages' => [$this->customizedMessage()],
            ]),
            'notification_messages.destroy' => fn (): TestResponse => $this->deleteJson(route('api.notification_messages.destroy'), [
                'notification_class' => BuilderHeraldNotification::class,
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customizedMessage(): array
    {
        return [
            'notification_class' => BuilderHeraldNotification::class,
            'locale' => 'en',
            'channel' => GetUserNotificationsAction::CHANNEL_MAIL,
            'subject' => 'Custom subject',
            'message' => '<p>Custom message</p>',
            'customized' => true,
        ];
    }
}
