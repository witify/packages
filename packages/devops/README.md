# witify/devops

Health endpoint that reports the state of a Laravel application to the Witify portal.

The package exposes `GET /api/devops/health`, protected by a bearer token. The response carries the latest results of the [spatie/laravel-health](https://github.com/spatie/laravel-health) checks registered by the application, plus the metadata the portal needs to link the application to its GitHub repository, Sentry projects, hosting and backup bucket.

It also ships three generic checks, `CpuCheck`, `FailedJobsCheck` and `MailCheck`, and the `ClientFacingCheck` base class for checks whose label and message are shown to the client in French and English.

## Requirements

| | |
|---|---|
| PHP | 8.0 to 8.4 |
| Laravel | 8.75 to 13 |
| Database | any, only for the `failed_jobs` table read by `FailedJobsCheck` and the health results table when you keep the default result store |

`spatie/laravel-health` and `spatie/cpu-load-health-check` are installed with the package. `spatie/laravel-backup` is optional: when it is present, the backup name is reported to the portal.

## Installation

```bash
composer require witify/devops
```

The service provider is discovered automatically.

Add the variable to `.env` (and an empty placeholder to `.env.example`):

```dotenv
PORTAL_HEALTH_TOKEN=
```

`PORTAL_HEALTH_TOKEN` is the secret the portal sends. Generate a random one per application. The endpoint answers `404` while the token is empty, so nothing is exposed before you configure it.

The version of the application needs no configuration: it is the latest GitHub release, which the portal sends with each health request (see [Release version](#release-version)).

The GitHub repository is read from `.git/config`. A deployment without a checkout, such as Laravel Cloud, can set it with `DEVOPS_GITHUB_REPOSITORY=owner/repo`. On Laravel Cloud this is optional: the package reports the Laravel Cloud environment and the portal reads the repository from Laravel Cloud. When the frontend reports to its own Sentry project, `SENTRY_FRONTEND_DSN` (or `VITE_SENTRY_DSN` when `SENTRY_FRONTEND_DSN` is empty) adds it to the reported projects.

### 1. Configure laravel-health

Skip this step if the application already uses laravel-health.

```bash
php artisan vendor:publish --tag="health-config"
php artisan vendor:publish --tag="health-migrations"
php artisan migrate
```

The default result store keeps the results in the database. Both the migration and the config are documented in the [laravel-health docs](https://spatie.be/docs/laravel-health).

The published config sends the failure mails to `your@example.com`, an address nobody reads. Replace it in `config/health.php` so the alerts reach the monitoring group:

```php
'mail' => [
    'to' => env('HEALTH_NOTIFICATIONS_MAIL_TO', 'monitoring@witify.io'),
    // ...
],
```

When the application uses `spatie/laravel-backup`, do the same in `config/backup.php`, under `notifications.mail`:

```php
'to' => env('BACKUP_NOTIFICATIONS_MAIL_TO', 'monitoring@witify.io'),
```

`monitoring@witify.io` is the Google group that receives the alerts of every application: change its members, not the code, when the team changes. Set the variable only for a deployment whose alerts go elsewhere.

### 2. Register the checks

Checks are project configuration, so the application registers them, not the package. Create `app/Providers/HealthServiceProvider.php`:

```php
<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Checks\BackupsCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Witify\Devops\Checks\CpuCheck;
use Witify\Devops\Checks\FailedJobsCheck;
use Witify\Devops\Checks\MailCheck;

class HealthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Health::checks([
            CpuCheck::new(),
            FailedJobsCheck::new(),
            MailCheck::new(),
            UsedDiskSpaceCheck::new(),
            DatabaseCheck::new(),
            DebugModeCheck::new(),
            EnvironmentCheck::new(),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(4),
            BackupsCheck::new()
                ->name('Database Backup')
                ->onDisk('backup')
                ->locatedAt(config('backup.backup.name'))
                ->youngestBackShouldHaveBeenMadeBefore(now()->subDays(1)->subHours(2))
                ->atLeastSizeInMb(1),
        ]);
    }
}
```

Keep only the checks that apply. An application without a queue worker has no `QueueCheck`, an application without Redis has no `RedisCheck`. The portal displays whatever the application reports.

`FailedJobsCheck` fails while a job failed in the last 24 hours, then recovers by itself. An older row of `failed_jobs` does not keep it red. Change the window with `FailedJobsCheck::new()->failedInTheLastHours(48)`. The check ignores the failed probes of `QueueCheck`, which `QueueCheck` already reports. Schedule `queue:prune-failed` so the table does not grow, for example `$schedule->command('queue:prune-failed', ['--hours' => 24 * 30])->daily()`.

`MailCheck` verifies that the application sends its emails. In production it fails when the default mailer is `log` or `array`, which record the emails instead of sending them. With an SMTP mailer it also connects, starts TLS and logs in, then disconnects, without sending an email. See [Mail check](#mail-check).

On Laravel Cloud, the package removes `CpuCheck` (and any `CpuLoadCheck`) and `UsedDiskSpaceCheck` from the registered checks. In a container, the CPU load and the number of cores are those of the shared host, and the disk is rebuilt on every deploy and filled mostly by the deployed image: neither warns about something you can act on. Keep them in the list: they still run on a Forge server.

`BackupsCheck::onDisk()` builds the disk at boot, so an S3 disk without credentials crashes every request. Register the backup checks only when the disk is configured, for example `if (filled(config('filesystems.disks.backup.region')))`.

Register the provider:

- Laravel 8 to 10: add `App\Providers\HealthServiceProvider::class` to the `providers` array of `config/app.php`.
- Laravel 11 to 13: add it to `bootstrap/providers.php`.

### 3. Schedule the checks

The checks run from the scheduler. The portal reads the stored results, so results must exist before the portal calls the endpoint.

Laravel 8 to 10, in `app/Console/Kernel.php`:

```php
protected function schedule(Schedule $schedule): void
{
    $schedule->command('health:check')->everyMinute();
    $schedule->command('health:schedule-check-heartbeat')->everyMinute();
    $schedule->command('health:queue-check-heartbeat')->everyMinute();
    $schedule->command('model:prune', ['--model' => \Spatie\Health\Models\HealthCheckResultHistoryItem::class])->daily();
}
```

Laravel 11 to 13, in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

Schedule::command('health:check')->everyMinute();
Schedule::command('health:schedule-check-heartbeat')->everyMinute();
Schedule::command('health:queue-check-heartbeat')->everyMinute();
Schedule::command('model:prune', ['--model' => HealthCheckResultHistoryItem::class])->daily();
```

The `health:schedule-check-heartbeat` line is only needed when `ScheduleCheck` is registered, and the `health:queue-check-heartbeat` line only when `QueueCheck` is registered. Without its heartbeat, the check fails.

### 4. Verify

```bash
php artisan health:check
curl -H "Authorization: Bearer $PORTAL_HEALTH_TOKEN" https://app.example.com/api/devops/health
```

Then add the application in the portal with the same token.

## The endpoint

`GET /api/devops/health` with the header `Authorization: Bearer <PORTAL_HEALTH_TOKEN>`.

| Response | Meaning |
|---|---|
| `404` | no token configured on the application |
| `403` | the token does not match |
| `200` | the payload below |

```json
{
    "app": "Client Example",
    "checked_at": "2026-08-06T14:00:00Z",
    "checks": [
        {
            "name": "FailedJobs",
            "label_client": { "fr": "Aucune tâche de fond en échec dans les dernières 24 h", "en": "No failed background jobs in the last 24 h" },
            "status": "failed",
            "message": { "fr": "2 tâches de fond en échec dans les dernières 24 h", "en": "2 failed background jobs in the last 24 h" },
            "meta": { "failed_jobs_count": 2, "window_hours": 24 }
        },
        {
            "name": "Database",
            "label_client": null,
            "status": "ok",
            "message": null,
            "meta": []
        }
    ],
    "meta": {
        "environment": "production",
        "sprintify_version": "1.0.0",
        "sentry_project_id": 123456,
        "sentry_project_ids": [123456, 654321],
        "github_repository": "witify/client-example",
        "hosting": { "provider": "laravel_cloud", "environment_id": "env-9f3c2b1a", "commit_sha": "a1b2c3d4e5f6" },
        "backup": { "bucket": "client-backups", "prefix": "https---client-example-com" }
    }
}
```

- `checked_at` is `null` and `checks` is empty until `health:check` has stored results.
- `label_client` and a bilingual `message` are present for `ClientFacingCheck` subclasses. Other checks report the message laravel-health stored, in both languages.
- `sprintify_version` carries the [release version](#release-version) the portal sent, `null` when it sent none. The key name is part of the contract with the portal, whatever the application is.
- `sentry_project_id` comes from `SENTRY_LARAVEL_DSN` or `SENTRY_DSN`, `null` when there is none.
- `sentry_project_ids` lists every Sentry project of the application once: the one of `sentry_project_id` first, then those of `sentry_additional_dsns` (`SENTRY_FRONTEND_DSN` or `VITE_SENTRY_DSN` by default). It is empty when there is none.
- `github_repository` is `DEVOPS_GITHUB_REPOSITORY` when it holds `owner/repo` (or a `https://github.com/owner/repo` URL, normalized). Otherwise it is read from the `origin` remote of `.git/config` in the deployed checkout and cached for seven days; a missing repository is not cached. A value that is neither is ignored.
- `hosting` is always present. `provider` is `laravel_cloud` when the process runs on Laravel Cloud (`LARAVEL_CLOUD=1` or `LARAVEL_CLOUD_ENV_UUID` set), `null` elsewhere. `environment_id` is `LARAVEL_CLOUD_ENV_UUID`, `commit_sha` is `LARAVEL_CLOUD_COMMIT_SHA` or `LARAVEL_CLOUD_COMMIT`; both are `null` when absent.
- `backup` reports the `bucket` of the backup disk and the backup name of spatie/laravel-backup. Both are `null` when absent.

The response is sent with `Cache-Control: no-store, private`.

### Release version

The repositories are private, so an application cannot read its GitHub releases without a GitHub token. The portal reads them and sends the tag of the latest one in the `X-Release-Version` header of its health request. The package keeps it in the default cache store.

- Only `1.2.3` and `v1.2.3` are accepted. Any other value is ignored.
- A version the portal stopped sending disappears after seven days.
- An application the portal does not call has no version: the developer console hides the line.

## Client-facing checks

A `ClientFacingCheck` describes a business process the client understands. Its label and message exist in French and English, resolved on the application so the portal never translates.

```php
<?php

namespace App\Health;

use App\Models\Order;
use Spatie\Health\Checks\Result;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Witify\Devops\Checks\ClientFacingCheck;
use Witify\Devops\ValueObjects\LocalizedTextData;

class ShopifyImportCheck extends ClientFacingCheck
{
    public function clientLabel(): LocalizedTextData
    {
        return new LocalizedTextData(
            'Aucune commande Shopify non importée depuis plus de 15 minutes',
            'No Shopify order left unimported for more than 15 minutes',
        );
    }

    public function clientMessage(StoredCheckResult $result): LocalizedTextData
    {
        return $this->message((int) ($result->meta['pending_orders'] ?? 0));
    }

    public function run(): Result
    {
        $count = Order::query()->pendingImportFor(15)->count();

        if ($count === 0) {
            return Result::make()->ok();
        }

        return Result::make()
            ->failed($this->message($count)->fr)
            ->meta(['pending_orders' => $count]);
    }

    private function message(int $count): LocalizedTextData
    {
        return new LocalizedTextData(
            "{$count} commandes en attente d'importation",
            "{$count} orders waiting to be imported",
        );
    }
}
```

`clientMessage()` rebuilds the message from the stored `meta` because the portal reads stored results, not the `Result` returned by `run()`. Use `LocalizedTextData::fromTranslation()` and `fromTranslationChoice()` when the texts live in language files.

## Mail check

`MailCheck` reports an application that does not send its emails, for example a server left with `MAIL_MAILER=log`: Laravel then writes each email to the log and sends nothing.

```php
MailCheck::new()
    ->timeoutInSeconds(5)
    ->checkConnectionEveryMinutes(15)
    ->retryFailedConnectionEveryMinutes(5),
```

The three values are the defaults.

| Default mailer | Result |
|---|---|
| `log` or `array` transport, in production | `failed`, "Emails are written to the log, not sent" |
| `log` or `array` transport, in another environment | `ok` |
| `failover` or `roundrobin` whose mailers are all `log` or `array`, in production | `failed`, "Emails are written to the log, not sent" |
| a mailer Laravel cannot build: unknown transport, driver that is not installed, `failover` that lists itself | `failed`, "The mail configuration is invalid" |
| SMTP | `ok` when the server accepts the login, `failed` when the connection or the login fails |
| any other transport (SES, an API driver, `failover`) | `ok`, the transport is not contacted |

- The SMTP login opens a connection, so its outcome is kept in the default cache store: 15 minutes for a successful login, 5 minutes for a failed one. Between two contacts the check reports the kept outcome. A value of `0` contacts the server at every run.
- After a fix, the check turns `ok` within 5 minutes. Corrected credentials, or another host or port, are verified at the next run.
- Do not slow the check down with `->everyFifteenMinutes()`. laravel-health stores a check it does not run as `skipped`, so the portal would show `skipped` 14 minutes out of 15, whatever the last result was.
- The server gets 5 seconds to answer, so a slow one does not block `health:check`. The delay applies to each answer, not to the whole login. A server that slows down after a refused login, as Postmark does, makes the next login method time out: the `reason` then starts with the refusal (`Login refused by the SMTP server: "535 ..."`). Such a contact takes about 15 seconds, which is why a failed login is only tried again every 5 minutes.
- The `meta` carries `mailer`, and for SMTP `host`, `port` and `connection_checked_at` (when the server was last contacted). A failure adds `failure` (`not_sent`, `not_configured` or `connection_failed`) and, except for `not_sent`, its `reason`: the error of Laravel, or the answer of the SMTP server with its `code`, such as `535`. The username and the password are replaced by `***`: with Postmark, the username is the server token.
- The SMTP login needs Symfony Mailer 6.1 or later. Laravel 10 and later require it, and Laravel 9 installs it on PHP 8.1 and later. On Laravel 8, and on Laravel 9 with Symfony Mailer 6.0, only the mailer type is verified.

To verify the connection by hand, without sending an email:

```bash
php artisan tinker --execute '$transport = Mail::mailer()->getSymfonyTransport(); $transport->start(); echo "ok", PHP_EOL; $transport->stop();'
```

## Developer console

The package serves a developer console at `/devops` and the results page of laravel-health at `/status`. The console lists the monitoring tools installed in the application, with the URL each package serves according to its own configuration:

| Tool | Detected when | URL |
|---|---|---|
| Laravel Health | the `/status` page is enabled | `devops.console.health_path` |
| Laravel Horizon | `laravel/horizon` is installed | `config('horizon.path')` |
| Laravel Pulse | `laravel/pulse` is installed | `config('pulse.path')` |
| Laravel Telescope | `laravel/telescope` is installed | `config('telescope.path')` |
| Logs | `opcodesio/log-viewer` or `arcanedev/log-viewer` is installed | the route path of the installed package |

Below the tools, the page shows the latest health run, the integrations of the deployment, the application information (environment, the version served, which is `config('app.version')` when the application has one, the latest [release version](#release-version), PHP and Laravel versions, debug and maintenance modes, cached configuration and routes, GitHub repository, hosting, commit, Sentry projects, and the Laravel Cloud environment when the application runs there) and, when `sentry/sentry-laravel` is installed, the Sentry test. A value the server does not know shows a dash.

The page follows the light or dark theme of the browser.

### Health checks

The console lists every check of the latest run, the ones that need attention first: its status, the value it read (`42%`), and, for a check that does not pass, the message laravel-health stored and a hint that says what to do. The hints cover the checks of laravel-health and of this package (`Database`, `Cache`, `DebugMode`, `Environment`, `Schedule`, `Queue`, `Horizon`, `Redis`, `UsedDiskSpace`, `Backups`, `FailedJobs`, `Cpu`, `Mail`); another check shows its message alone. A note says so when the results are more than five minutes old, which means the scheduler stopped running `health:check`. While no check has run, the card says how to run them and offers to refresh the page.

### Integrations

The console lists the outside services the deployment is configured for. Each line is a boolean read from the configuration at run time: never a key, a DSN or an address.

| Key | Configured when |
|---|---|
| `sentry_backend` | `devops.sentry_dsn` or `sentry.dsn` is filled |
| `sentry_frontend` | `devops.sentry_additional_dsns` holds a DSN |
| `mail` | the default mailer is neither `log` nor `array` |
| `portal_token` | `devops.token` is filled |
| `backups` | the disk `devops.backup_disk` is declared; an S3 disk also needs its region and bucket, and its key and secret together or neither (an IAM role, a `credentials` provider) |
| `object_storage` | a disk of `devops.storage_disks` is an S3 disk; by default the default disk and the disks named by `filesystems.private` and `filesystems.brand` |
| `queue_worker` | the default queue connection is not `sync` |
| `realtime` | the driver of the default broadcasting connection, whatever its name, is Reverb, Pusher or Ably, with its credentials |
| `ai_provider` | the default provider of `config/ai.php` has a key; the line is hidden when the application has no `ai` configuration |

An application adds its own integrations, replaces a detected one or hides one from a service provider:

```php
use Witify\Devops\Actions\GetIntegrationsAction;
use Witify\Devops\Integrations;

public function boot(): void
{
    Integrations::register('stripe', 'Stripe', fn (): bool => filled(config('services.stripe.secret')), 'STRIPE_SECRET');
    Integrations::forget(GetIntegrationsAction::REALTIME);
}
```

The last argument is a short hint shown beside the label, usually the name of the variable to set. `Witify\Devops\Actions\GetIntegrationsAction::handle()` returns the same list as `IntegrationData` objects, for an application that shows it on a page of its own.

### Sentry test

The button sends a test exception and the console tells what became of it:

| Outcome | Meaning |
|---|---|
| `sent` | Sentry accepted the event; its id is shown |
| `dropped` | the configuration of the SDK dropped the event before it left: a sample rate, an ignored exception, a `before_send` |
| `not_delivered` | the event left the server and Sentry did not accept it: a wrong DSN, a host out of reach, a closed project, a quota |
| `not_configured` | no DSN is set |

Telling `sent` from `not_delivered` needs `sentry/sentry` 4, where the answer of the transport can be read. With an older SDK the event id alone decides: `sent` with an id, `dropped` without. `Witify\Devops\Actions\SendSentryTestEventAction::handle()` returns the outcome as a `SentryTestResultData`.

### Echo test

Set `devops.console.echo_channel` to the private channel of the authenticated user to add an Echo test to the console. `{id}` is replaced by the user id:

```php
'console' => [
    // ...
    'echo_channel' => 'user.{id}',
],
```

The card opens a Laravel Echo connection with the application's default broadcaster (Pusher or Reverb, read from `config/broadcasting.php`), listens on the channel and, on click, broadcasts `devops.echo_test` from `POST /devops/echo-test`. The event appears in the card when it comes back over the WebSocket, so the whole chain is verified: server, WebSocket server, channel authorization. The card stays hidden while `echo_channel` is null or while the default broadcaster is neither Pusher nor Reverb. The channel must be authorized in `routes/channels.php`, and `/broadcasting/auth` must be registered.

## Health notification

`Witify\Devops\Notifications\CheckFailedNotification` is the laravel-health failure notification with the URL of the application in the mail subject (`Health check failed on https://app.example.com`), so the recipient sees which deployment fails before opening the mail. Register it in `config/health.php` in place of the Spatie class:

```php
'notifications' => [
    'notifications' => [
        \Witify\Devops\Notifications\CheckFailedNotification::class => ['mail'],
    ],
],
```

Throttling, channels and recipients stay those of laravel-health.

Both pages are served behind the `devops.console.middleware` list, which defaults to `['web', 'auth']`. **Add the middleware that restricts them to your administrators** before deploying, for example:

```php
'console' => [
    'path' => 'devops',
    'health_path' => 'status',
    'middleware' => ['web', 'auth', 'role:admin'],
    'links' => [],
],
```

Set `path` or `health_path` to `null` to disable a page, for example when the application already serves its own `/status` route. Use `links` to override a detected URL or to add a tool the detection cannot see:

```php
'links' => [
    'logs' => '/my-log-viewer',
    'forge' => ['label' => 'Forge', 'description' => 'Server panel', 'url' => 'https://forge.laravel.com/servers/1234'],
],
```

The page is a standalone Blade view with its own styles, so it works with any frontend stack. Publish it with `--tag="devops-views"` to adapt it.

## Configuration

Publish the config only when a default needs to change:

```bash
php artisan vendor:publish --tag="devops-config"
```

| Key | Default | Purpose |
|---|---|---|
| `token` | `env('PORTAL_HEALTH_TOKEN')` | bearer token expected by the endpoint |
| `route.prefix` | `api/devops` | URL prefix of the endpoint |
| `route.middleware` | `['api']` | middleware groups applied before the token check |
| `sentry_dsn` | `env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN'))` | DSN parsed for the Sentry project id |
| `sentry_additional_dsns` | `env('SENTRY_FRONTEND_DSN') ?: env('VITE_SENTRY_DSN')`, when set | DSNs of the other Sentry projects, such as the frontend one |
| `github_repository` | `env('DEVOPS_GITHUB_REPOSITORY')` | GitHub repository as `owner/repo`, which wins over `.git/config` |
| `backup_disk` | `backup` | filesystem disk whose `bucket` is reported |
| `storage_disks` | `null` | disks that hold the application's files, read by the « Object storage » integration; `null` reads the default, `private` and `brand` disks |
| `console.path` | `devops` | path of the developer console, `null` disables it |
| `console.health_path` | `status` | path of the laravel-health results page, `null` disables it |
| `console.middleware` | `['web', 'auth']` | middleware of both console pages |
| `console.links` | `[]` | tool URLs to override or add |
| `console.echo_channel` | `null` | private channel of the Echo test, `null` hides it |

Translations of the bundled checks and of the console can be published with `--tag="devops-translations"`.

## Changelog and upgrades

See the [CHANGELOG](https://github.com/witify/packages/blob/main/CHANGELOG.md) of the monorepo. Every package shares the same version number.

## Contributing

This repository is a read-only split of [witify/packages](https://github.com/witify/packages). Open pull requests there, in `packages/devops`.
