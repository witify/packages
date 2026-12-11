# Changelog

All notable changes to the packages are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and every package shares the same version number.

## [Unreleased]

## [1.12.0] - 2026-12-11

### Changed

- `witify/devops`: on Laravel Cloud, the package removes `CpuCheck` (and any `CpuLoadCheck`) and `UsedDiskSpaceCheck` from the registered checks once the application has booted. A container reads the CPU load and the cores of the shared host, and a disk rebuilt on every deploy, so these checks failed with nothing to act on. A project keeps one list of checks for Forge and for Laravel Cloud.
- `witify/devops`: the README tells to send the laravel-health and laravel-backup mails to `env('HEALTH_NOTIFICATIONS_MAIL_TO', 'monitoring@witify.io')` and `env('BACKUP_NOTIFICATIONS_MAIL_TO', 'monitoring@witify.io')`, in place of the `your@example.com` of the published config.

## [1.11.0] - 2026-12-10

### Added

- `witify/devops`: the developer console lists the integrations of the deployment (Sentry server and browser, mail, Witify portal, backups, object storage, queue worker, realtime, AI provider) with whether each is configured. It reads the configuration at run time and shows a boolean, never a value. `Witify\Devops\Integrations::register()` adds an integration or replaces a detected one, `Integrations::forget()` hides one, and `GetIntegrationsAction` returns the list. `devops.storage_disks` names the disks the « Object storage » line reads.
- `witify/devops`: the developer console lists every check of the latest health run, the ones that need attention first, each with the value it read and, when it does not pass, the stored message and a hint that says what to do. It warns when the results are more than five minutes old. `GetHealthChecksAction` returns the list.
- `witify/devops`: the Sentry test of the console tells what became of the test exception: `sent`, `dropped` by the configuration of the SDK, `not_delivered` (it left and Sentry did not accept it) or `not_configured`. With `sentry/sentry` 4 it reads the answer of the transport, so a refused event is no longer reported as sent. `SendSentryTestEventAction` returns the outcome, and the controller flashes it as `devops.sentry_test_outcome` beside the event id.
- `witify/devops`: the application card of the console shows the version the application serves (`config('app.version')`, `ApplicationInfoData::$appVersion`) beside the latest release the portal sent, the hosting on every deployment (« Laravel Cloud » or « Outside Laravel Cloud »), the commit and, on Laravel Cloud, the environment. A value the server does not know shows a dash. The console has a « Refresh » button, tells how to run the checks while none has run, and its application name leads back to the application.

### Changed

- `witify/devops`: the developer console has a new look, in the style of Navark, and follows the light or dark theme of the browser. A published `console.blade.php` keeps working and keeps its old look: publish the view again to get the new sections. Such a view shows nothing after a test exception that was not sent, where it used to say « sent ».
- `witify/devops`: the button of the Sentry test reads « Send a test exception » and its confirmation « Test exception sent to Sentry ».

## [1.10.0] - 2026-12-09

### Changed

- `witify/devops`: `FailedJobsCheck` counts only the jobs that failed in the last 24 hours, so it recovers by itself and one old row of `failed_jobs` no longer keeps it red. `failedInTheLastHours()` changes the window. The check ignores the failed probes of `QueueCheck` (`HealthQueueJob`), which `QueueCheck` already reports. The label and the message name the window, and the `meta` of a failed result has `window_hours`.

## [1.9.0] - 2026-12-07

### Changed

- `witify/notifications`: the default of `notifications.routes.admin_middleware` is `['web', 'auth', 'can:viewNotificationPreviews']`. `Witify\Notifications\Policies\NotificationPreviewGate` names the ability (`ABILITY`) and its middleware (`MIDDLEWARE`). See Security for the upgrade.

### Security

- `witify/notifications`: a notification preview is addressed to the administrator who views it, or to a fictitious John Doe when nobody is logged in. Before, it took the first user of the database as recipient, so the previews showed the name, the email and the phone of a real account. The locale of the preview is set on a copy of the viewer, so the logged-in user does not change.
- `witify/notifications`: the notification previews and the texts editor (`GET api/herald-notifications`, `POST api/herald-notifications/{notification_class}`, `PATCH api/notification-messages/batch`, `DELETE api/notification-messages`) are denied by default. Before, any logged-in account could read the previews and rewrite the emails when the application kept the default `admin_middleware`. The package defines the `viewNotificationPreviews` gate as `false` until the application defines it. A list that only authenticates (`web`, `api`, `auth`, `auth:<guard>`, `auth.session`, `verified`), such as the former default `['web', 'auth']` in a published config, gets the `can:viewNotificationPreviews` check added.

  Upgrade: an application that already restricts `admin_middleware` with its own middleware (for example `['web', 'auth', 'role:admin']`) changes nothing. Any other application must grant access, or its administrators get a 403 on these routes: define the gate in a service provider, `Gate::define('viewNotificationPreviews', fn (User $user): bool => $user->isAdmin());`, or put its role middleware in `notifications.routes.admin_middleware`.

## [1.8.0] - 2026-12-03

### Added

- `witify/devops`: `MailCheck` reports an application that does not send its emails. In production it fails when the default mailer is `log` or `array`. It fails in any environment when Laravel cannot build the mailer, for example when its driver is not installed. With an SMTP mailer it connects, starts TLS and logs in without sending an email, and fails with the reason of the server in its `meta`, credentials removed. A successful login is kept for 15 minutes and a failed one for 5 minutes, so the server is not contacted at every run. The label and the message are sent to the portal in French and English.

### Fixed

- `witify/devops`: the README schedules `health:queue-check-heartbeat`, which `QueueCheck` needs. Without it the check fails.

## [1.7.0] - 2026-11-24

### Added

- `witify/devops`: `DEVOPS_GITHUB_REPOSITORY` (config key `github_repository`) sets the GitHub repository as `owner/repo`; a `https://github.com/owner/repo` URL is normalized and any other value is ignored. It wins over `.git/config`, which a deployment without a checkout lacks. On Laravel Cloud it is optional: the portal can read the repository from Laravel Cloud.
- `witify/devops`: the health payload reports `meta.sentry_project_ids`, every Sentry project of the application once, the one of `sentry_dsn` first, then those of the new `sentry_additional_dsns` config key (`SENTRY_FRONTEND_DSN`, or `VITE_SENTRY_DSN` when it is empty, by default). `meta.sentry_project_id` is unchanged.
- `witify/devops`: the health payload reports `meta.hosting`, with `provider` (`laravel_cloud` or `null`), `environment_id` and `commit_sha`, read from the variables Laravel Cloud injects.
- `witify/devops`: the developer console shows every Sentry project and, on Laravel Cloud, the hosting and its environment id.

### Fixed

- `witify/devops`: a configured `DEVOPS_GITHUB_REPOSITORY` bypasses the cache; `.git/config` is the fallback, and only a repository found there is cached.

## [1.6.0] - 2026-11-24

### Added

- `witify/devops`: the version of the application is its latest GitHub release. The portal sends it in the `X-Release-Version` header of the health request, the package keeps it in the cache and shows it in the developer console.

### Changed

- `witify/devops`: the developer console hides the version when none is known, instead of showing it as unknown.

### Removed

- `witify/devops`: `APP_VERSION` and the `devops.version` config key are no longer read. Remove both from the application.

## [1.5.0] - 2026-10-14

### Added

- `witify/devops`: runs on Laravel 13. The `illuminate/*` constraints accept `^13.0`, the test suite runs on Testbench 11 and PHPUnit 12, and CI adds the PHP 8.4 + Laravel 13 pair.

## [1.4.1] - 2026-09-24

### Fixed

- `witify/notifications`: the two migrations carry the names the applications already recorded when the module was local (`2023_04_20_173507_create_notifications_table`, `2025_08_05_191344_create_notification_messages`). Dated 2026-09-24, they ran after any application migration that touches the `notifications` table, which broke every fresh database (tests, CI, new installs); named as before, they sort first and an existing database counts them as run.

## [1.4.0] - 2026-09-24

### Added

- `witify/support`: `IsResourceTrait` gives a default `getResourceColor()` of `gray`, so a model only declares its color when it has one. `BelongsToSearchConstraint` accepts `Expression` columns.

### Changed

- `witify/support`: `search()` treats the keyword as a literal (its `%` and `_` are escaped, with the escape character bound so SQLite behaves like MySQL), no longer wraps the columns in `LOWER()` (the collation already ignores case and `LOWER()` defeated the indexes) and no longer replaces the builder with the return value of a callback. Reconciled from agnico.
- `witify/support`: the password confirmation counts the wrong attempts per user and per action, and a right password wipes the count. Reconciled from agnico.

## [1.3.1] - 2026-09-24

### Fixed

- `witify/notifications`: marking a notification as read failed with a mass assignment exception; the controller now uses `markAsRead()`.
- `witify/devops`: the Echo test of the console threw `Echo is not a constructor` with the browser build of laravel-echo 2, which exposes the class as its default export.

## [1.3.0] - 2026-09-24

### Added

- `witify/notifications`: Herald, extracted from the `Notification` and `NotificationPreview` modules of Sprintify, PHP and Vue in one package: `HeraldNotification` and `HeraldOptions`, the previews and the editable texts, the per-user channel settings, the inbox with its API, the daily schedule command, `HeraldNotificationDispatch`. The application registers its notifications with `Herald::register()` instead of an enum, its user model implements `HeraldUser`, and the Vue pages are consumed from `vendor/` through the `@witify/notifications` alias with the host services injected by `configureNotifications()`. Requires `witify/support`.

- `witify/support`: the base classes of the Sprintify applications, extracted from `src/Support` and `modules/Utils`: `Action`, `Controller` with `confirmRequest()` and `rateLimit()`, `BaseResource`, `BaseQueryBuilder` and the search classes, the JSON exceptions, `IsResource` with `resource_data`, `SanitizesHtmlTrait` with `RichTextSanitizer` and its published allow-list, `MailMessage`, `DatabaseChannel` with the `NewNotification` broadcast, `ModuleServiceProvider` with the shared-data and user-notification registries. The values the package needs from the application go through `Host` resolvers and the `support` config; the texts through the `support::` translations. Runs on PHP 8.2 to 8.4 and Laravel 11 and 12.

## [1.2.0] - 2026-09-23

### Added

- `witify/devops`: Echo test in the developer console. Set `devops.console.echo_channel` to the private channel of the authenticated user (e.g. `user.{id}`); the console then broadcasts a test event from `POST /devops/echo-test` and shows it when it comes back over the WebSocket. Hidden while the key is null or while the default broadcaster is neither Pusher nor Reverb.
- `witify/devops`: `Witify\Devops\Notifications\CheckFailedNotification`, the laravel-health failure notification with the application URL in the mail subject. Register it in `config/health.php`.

## [1.1.1] - 2026-09-22

### Changed

- `witify/devops`: the developer console now matches the Sprintify console (icons, cards, texts) and shows the Sentry event id after a test exception.

## [1.1.0] - 2026-09-22

### Added

- `witify/devops`: developer console at `/devops` listing the installed monitoring tools (Health, Horizon, Pulse, Telescope, Logs) with a health summary, the application information and a Sentry test button, plus the laravel-health results page at `/status`. Both paths and their middleware are configurable, `devops.console.links` overrides or adds tools.

## [1.0.0] - 2026-09-21

### Added

- `witify/devops`: health endpoint `GET /api/devops/health` for the Witify portal, `ClientFacingCheck` base class, `CpuCheck` and `FailedJobsCheck`. Extracted from the Sprintify `Devops` module. Runs on PHP 8.0 to 8.4 and Laravel 8.75 to 12.
