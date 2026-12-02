<?php

namespace Witify\Devops\Tests;

use Error;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use ReflectionMethod;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Enums\Status;
use Spatie\Health\Facades\Health;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Witify\Devops\Checks\MailCheck;
use Witify\Devops\Tests\Fixtures\FakeEsmtpTransport;

class MailCheckTest extends TestCase
{
    private const USERNAME = 'postmark-server-token-1f2e3d';

    private const PASSWORD = 'postmark-secret-password-9a8b7c';

    /**
     * @var resource|null
     */
    private $stub = null;

    protected function tearDown(): void
    {
        if (is_resource($this->stub)) {
            proc_terminate($this->stub);
            proc_close($this->stub);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_mailer_that_records_the_emails_fails_in_production(): void
    {
        foreach (['log', 'array'] as $mailer) {
            $this->useEnvironment('production');
            config()->set('mail.default', $mailer);

            $result = MailCheck::new()->run();

            $this->assertStatus(Status::failed(), $result);
            $this->assertSame('Les courriels sont écrits dans le journal, pas envoyés', $result->getNotificationMessage());
            $this->assertSame(['mailer' => $mailer, 'failure' => 'not_sent'], $result->meta);
        }
    }

    public function test_a_mailer_named_otherwise_that_writes_to_the_log_fails_in_production(): void
    {
        $this->useEnvironment('production');
        config()->set('mail.default', 'outgoing');
        config()->set('mail.mailers.outgoing', ['transport' => 'log']);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame(['mailer' => 'outgoing', 'failure' => 'not_sent'], $result->meta);
    }

    public function test_the_log_mailer_does_not_fail_outside_production(): void
    {
        foreach (['local', 'staging', 'testing'] as $environment) {
            $this->useEnvironment($environment);
            config()->set('mail.default', 'log');

            $result = MailCheck::new()->run();

            $this->assertStatus(Status::ok(), $result);
            $this->assertSame(['mailer' => 'log'], $result->meta);
        }
    }

    public function test_a_failover_mailer_fails_in_production_only_when_all_its_mailers_record_the_emails(): void
    {
        $this->useEnvironment('production');
        config()->set('mail.default', 'failover');
        config()->set('mail.mailers.log', ['transport' => 'log']);
        config()->set('mail.mailers.array', ['transport' => 'array']);
        config()->set('mail.mailers.failover', ['transport' => 'failover', 'mailers' => ['log', 'array']]);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame(['mailer' => 'failover', 'failure' => 'not_sent'], $result->meta);

        // The default of Laravel, which falls back to the log, sends emails.
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 2525]);
        config()->set('mail.mailers.failover.mailers', ['smtp', 'log']);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::ok(), $result);
        $this->assertSame(['mailer' => 'failover'], $result->meta);
    }

    public function test_a_mailer_that_lists_itself_fails_without_being_built(): void
    {
        // Laravel builds such a mailer until the memory runs out.
        config()->set('mail.default', 'failover');
        config()->set('mail.mailers.backup', ['transport' => 'failover', 'mailers' => ['log', 'failover']]);
        config()->set('mail.mailers.failover', ['transport' => 'failover', 'mailers' => ['backup']]);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame([
            'mailer' => 'failover',
            'reason' => 'Mailer [failover] lists itself in its mailers.',
            'failure' => 'not_configured',
        ], $result->meta);
    }

    public function test_a_driver_that_is_not_installed_fails_without_stopping_the_other_checks(): void
    {
        // What Laravel throws for "ses" without the AWS SDK: an Error, which
        // laravel-health does not catch.
        config()->set('mail.default', 'ses');
        config()->set('mail.mailers.ses', ['transport' => 'devops-test']);
        config()->set('devops.token', 'expected-health-token');
        $this->app->make('mail.manager')->extend('devops-test', function (): void {
            throw new Error('Class "Aws\Ses\SesClient" not found');
        });

        Health::clearChecks();
        Health::checks([MailCheck::new(), DebugModeCheck::new()]);

        Artisan::call(RunHealthChecksCommand::class, ['--no-notification' => true]);

        // Without results, health:check stopped before storing any.
        $checks = $this->withToken('expected-health-token')
            ->getJson('/api/devops/health')
            ->assertOk()
            ->json('checks');

        $this->assertIsArray($checks);
        $checks = array_column($checks, null, 'name');

        $this->assertSame(['DebugMode', 'Mail'], array_values(array_intersect(['DebugMode', 'Mail'], array_keys($checks))));
        $this->assertSame('failed', $checks['Mail']['status']);
        $this->assertSame([
            'fr' => 'La configuration des courriels est invalide',
            'en' => 'The mail configuration is invalid',
        ], $checks['Mail']['message']);
        $this->assertSame([
            'mailer' => 'ses',
            'reason' => 'Class "Aws\Ses\SesClient" not found',
            'failure' => 'not_configured',
        ], $checks['Mail']['meta']);
    }

    public function test_a_transport_that_does_not_exist_fails_without_crashing(): void
    {
        config()->set('mail.default', 'smpt');
        config()->set('mail.mailers.smpt', [
            'transport' => 'smpt',
            'username' => self::USERNAME,
            'password' => self::PASSWORD,
        ]);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame('not_configured', $result->meta['failure']);
        $this->assertStringContainsString('smpt', $result->meta['reason']);
        $this->assertStringStartsWith('La configuration des courriels est invalide : ', $result->getNotificationMessage());
    }

    public function test_no_credentials_appear_when_the_mailer_cannot_be_built(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', [
            'transport' => 'devops-test',
            'username' => self::USERNAME,
            'password' => self::PASSWORD,
        ]);
        $this->app->make('mail.manager')->extend('devops-test', function (): void {
            throw new Error('Cannot log in as ' . self::USERNAME . ' with ' . self::PASSWORD . ' or ' . base64_encode(self::PASSWORD));
        });

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame('Cannot log in as *** with *** or ***', $result->meta['reason']);
        $this->assertNoCredentials($result);
    }

    public function test_a_good_smtp_connection_is_ok(): void
    {
        $transport = $this->useSmtpTransport();
        Carbon::setTestNow(Carbon::parse('2026-08-06 14:00:00', 'UTC'));

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::ok(), $result);
        $this->assertSame('smtp.postmarkapp.com:587', $result->getShortSummary());
        $this->assertSame([
            'mailer' => 'smtp',
            'host' => 'smtp.postmarkapp.com',
            'port' => 587,
            'connection_checked_at' => '2026-08-06T14:00:00Z',
        ], $result->meta);
        $this->assertSame(1, $transport->startCount);
        $this->assertSame(1, $transport->stopCount);
    }

    public function test_the_connection_gets_a_short_timeout_that_does_not_stay_on_the_mailer(): void
    {
        $transport = $this->useSmtpTransport();
        $stream = $transport->getStream();
        $this->assertInstanceOf(SocketStream::class, $stream);
        $stream->setTimeout(60.0);

        MailCheck::new()->run();

        $this->assertSame(5.0, $transport->timeoutAtStart);
        $this->assertSame(60.0, $stream->getTimeout());

        $transport = $this->useSmtpTransport();
        $transport->exception = new TransportException('Connection timed out');

        MailCheck::new()->timeoutInSeconds(2)->checkConnectionEveryMinutes(0)->run();

        $this->assertSame(2.0, $transport->timeoutAtStart);
    }

    public function test_the_settings_survive_the_serialization_of_the_check(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();

        // laravel-health serializes the checks, for example to run them on
        // a queue.
        $check = unserialize(serialize(
            MailCheck::new()->timeoutInSeconds(2)->checkConnectionEveryMinutes(0)->retryFailedConnectionEveryMinutes(0)
        ));

        $this->assertInstanceOf(MailCheck::class, $check);

        $check->run();
        $check->run();

        $this->assertSame(2.0, $transport->timeoutAtStart);
        $this->assertSame(2, $transport->startCount);

        $transport->exception = null;

        $check->run();
        $check->run();

        $this->assertSame(4, $transport->startCount);
    }

    public function test_a_refused_login_fails_with_the_reason_in_the_meta(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame('smtp', $result->meta['mailer']);
        $this->assertSame('smtp.postmarkapp.com', $result->meta['host']);
        $this->assertSame(587, $result->meta['port']);
        $this->assertSame('connection_failed', $result->meta['failure']);
        $this->assertSame(535, $result->meta['code']);
        $this->assertStringContainsString('Failed to authenticate on SMTP server', $result->meta['reason']);
        $this->assertStringContainsString('535 5.7.8', $result->meta['reason']);
        $this->assertArrayHasKey('connection_checked_at', $result->meta);
        $this->assertStringStartsWith('La connexion au serveur de courriels a échoué : ', $result->getNotificationMessage());
        $this->assertSame(1, $transport->stopCount);
    }

    public function test_no_credentials_appear_in_the_result(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();

        $failed = MailCheck::new()->retryFailedConnectionEveryMinutes(0)->run();

        $transport->exception = null;

        $ok = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $failed);
        $this->assertStatus(Status::ok(), $ok);
        $this->assertNoCredentials($failed);
        $this->assertNoCredentials($ok);
        $this->assertStringContainsString('with username "***"', $failed->meta['reason']);
    }

    public function test_a_refused_connection_fails_without_crashing(): void
    {
        $this->skipUnlessTheServerIsContacted();

        // A port nothing listens on: the connection is refused at once.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $this->useTransport('smtp', new EsmtpTransport('127.0.0.1', $port));

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame('127.0.0.1', $result->meta['host']);
        $this->assertSame($port, $result->meta['port']);
        $this->assertSame('connection_failed', $result->meta['failure']);
        $this->assertStringContainsString('Connection could not be established', $result->meta['reason']);
        $this->assertArrayNotHasKey('code', $result->meta);
    }

    public function test_a_server_that_does_not_answer_fails_after_the_timeout_without_crashing(): void
    {
        $transport = $this->useStubServer('silent');
        $startedAt = microtime(true);

        $result = MailCheck::new()->timeoutInSeconds(1)->run();

        $this->assertLessThan(4.0, microtime(true) - $startedAt);
        $this->assertStatus(Status::failed(), $result);
        $this->assertSame('connection_failed', $result->meta['failure']);
        $this->assertStringContainsString('timed out', $result->meta['reason']);
        $this->assertArrayNotHasKey('code', $result->meta);
        $this->assertNoCredentials($result);
        $this->assertSame('', $transport->getStream()->getDebug());
    }

    public function test_a_refused_login_is_reported_when_the_server_then_stops_answering(): void
    {
        // Symfony only reports the timeout of the second login method: the
        // refusal of the first one is read from the conversation.
        $transport = $this->useStubServer('stalls-after-refusal');

        $result = MailCheck::new()->timeoutInSeconds(1)->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame(535, $result->meta['code']);
        $this->assertStringStartsWith('Login refused by the SMTP server: "535 5.7.8 Error: authentication failed". ', $result->meta['reason']);
        $this->assertStringContainsString('timed out', $result->meta['reason']);
        $this->assertNoCredentials($result);

        // The conversation holds the credentials: it must not stay on the mailer.
        $this->assertSame('', $transport->getStream()->getDebug());
    }

    public function test_a_transport_that_is_not_smtp_is_ok_without_a_connection(): void
    {
        $this->skipWithoutSymfonyMailer();
        $this->useEnvironment('production');
        $this->useTransport('ses', new NullTransport);

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::ok(), $result);
        $this->assertSame(['mailer' => 'ses'], $result->meta);
    }

    public function test_a_good_connection_is_not_opened_again_before_the_interval_ends(): void
    {
        $transport = $this->useSmtpTransport();
        Carbon::setTestNow(Carbon::parse('2026-08-06 14:00:00', 'UTC'));

        MailCheck::new()->run();

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:14:00', 'UTC'));
        $transport->exception = $this->refusedLogin();

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::ok(), $result);
        $this->assertSame('2026-08-06T14:00:00Z', $result->meta['connection_checked_at']);
        $this->assertSame(1, $transport->startCount);

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:16:00', 'UTC'));

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame(2, $transport->startCount);
    }

    public function test_a_failed_connection_is_not_tried_again_before_five_minutes(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();
        Carbon::setTestNow(Carbon::parse('2026-08-06 14:00:00', 'UTC'));

        $this->assertStatus(Status::failed(), MailCheck::new()->run());

        // The server accepts the login again, but it is not contacted yet.
        Carbon::setTestNow(Carbon::parse('2026-08-06 14:04:00', 'UTC'));
        $transport->exception = null;

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::failed(), $result);
        $this->assertSame(535, $result->meta['code']);
        $this->assertSame('2026-08-06T14:00:00Z', $result->meta['connection_checked_at']);
        $this->assertStringContainsString('Failed to authenticate on SMTP server', $result->meta['reason']);
        $this->assertSame(1, $transport->startCount);

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:06:00', 'UTC'));

        $result = MailCheck::new()->run();

        $this->assertStatus(Status::ok(), $result);
        $this->assertSame('2026-08-06T14:06:00Z', $result->meta['connection_checked_at']);
        $this->assertSame(2, $transport->startCount);
    }

    public function test_corrected_credentials_are_verified_at_the_next_run(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();

        $this->assertStatus(Status::failed(), MailCheck::new()->run());

        $transport->setPassword('corrected-password');
        $transport->exception = null;

        $this->assertStatus(Status::ok(), MailCheck::new()->run());
        $this->assertSame(2, $transport->startCount);
    }

    public function test_the_wait_after_a_failed_connection_can_be_disabled(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();
        $check = MailCheck::new()->retryFailedConnectionEveryMinutes(0);

        $this->assertStatus(Status::failed(), $check->run());
        $this->assertStatus(Status::failed(), $check->run());
        $this->assertSame(2, $transport->startCount);

        $transport->exception = null;

        $this->assertStatus(Status::ok(), $check->run());
        $this->assertSame(3, $transport->startCount);
    }

    public function test_the_interval_can_be_disabled(): void
    {
        $transport = $this->useSmtpTransport();
        $check = MailCheck::new()->checkConnectionEveryMinutes(0);

        $check->run();
        $check->run();

        $this->assertSame(2, $transport->startCount);
    }

    public function test_the_portal_receives_the_label_and_the_message_of_a_recording_mailer(): void
    {
        $this->useEnvironment('production');
        config()->set('mail.default', 'log');
        config()->set('devops.token', 'expected-health-token');

        Health::clearChecks();
        Health::checks([MailCheck::new()]);

        Artisan::call(RunHealthChecksCommand::class, ['--no-notification' => true]);

        $this->withToken('expected-health-token')
            ->getJson('/api/devops/health')
            ->assertOk()
            ->assertJsonPath('checks.0.name', 'Mail')
            ->assertJsonPath('checks.0.status', 'failed')
            ->assertJsonPath('checks.0.label_client.fr', 'Les courriels sont envoyés')
            ->assertJsonPath('checks.0.label_client.en', 'Emails are sent')
            ->assertJsonPath('checks.0.message.fr', 'Les courriels sont écrits dans le journal, pas envoyés')
            ->assertJsonPath('checks.0.message.en', 'Emails are written to the log, not sent');
    }

    public function test_the_portal_receives_the_message_of_a_failed_connection(): void
    {
        $transport = $this->useSmtpTransport();
        $transport->exception = $this->refusedLogin();
        config()->set('devops.token', 'expected-health-token');

        Health::clearChecks();
        Health::checks([MailCheck::new()->retryFailedConnectionEveryMinutes(0)]);

        Artisan::call(RunHealthChecksCommand::class, ['--no-notification' => true]);

        $this->withToken('expected-health-token')
            ->getJson('/api/devops/health')
            ->assertOk()
            ->assertJsonPath('checks.0.status', 'failed')
            ->assertJsonPath('checks.0.label_client.en', 'Emails are sent')
            ->assertJsonPath('checks.0.message.fr', 'La connexion au serveur de courriels a échoué')
            ->assertJsonPath('checks.0.message.en', 'The connection to the mail server failed')
            ->assertJsonPath('checks.0.meta.code', 535);

        $transport->exception = null;

        Artisan::call(RunHealthChecksCommand::class, ['--no-notification' => true]);

        $this->withToken('expected-health-token')
            ->getJson('/api/devops/health')
            ->assertOk()
            ->assertJsonPath('checks.0.status', 'ok')
            ->assertJsonPath('checks.0.message', null)
            ->assertJsonPath('checks.0.meta.host', 'smtp.postmarkapp.com');
    }

    private function useEnvironment(string $environment): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);
    }

    /**
     * Makes the default mailer use a fake SMTP transport set up like Postmark.
     */
    private function useSmtpTransport(): FakeEsmtpTransport
    {
        $this->skipWithoutSymfonyMailer();

        $transport = new FakeEsmtpTransport('smtp.postmarkapp.com', 587);
        $transport->setUsername(self::USERNAME);
        $transport->setPassword(self::PASSWORD);

        $this->useTransport('smtp', $transport);

        return $transport;
    }

    /**
     * Makes the default mailer talk to a local SMTP server, with the real
     * transport of Symfony. See Fixtures/smtp-stub.php for the modes.
     */
    private function useStubServer(string $mode): EsmtpTransport
    {
        $this->skipUnlessTheServerIsContacted();

        $stub = proc_open([PHP_BINARY, __DIR__ . '/Fixtures/smtp-stub.php', $mode], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($stub);
        $this->stub = $stub;

        $port = (int) fgets($pipes[1]);
        $this->assertGreaterThan(0, $port);

        $transport = new EsmtpTransport('127.0.0.1', $port);
        $transport->setUsername(self::USERNAME);
        $transport->setPassword(self::PASSWORD);

        $this->useTransport('smtp', $transport);

        return $transport;
    }

    private function useTransport(string $mailer, object $transport): void
    {
        config()->set('mail.default', $mailer);
        config()->set("mail.mailers.{$mailer}", ['transport' => 'devops-test']);

        $manager = $this->app->make('mail.manager');
        $manager->extend('devops-test', fn (): object => $transport);
        $manager->forgetMailers();
    }

    /**
     * The exception Symfony throws when the server answers 535 to the login.
     */
    private function refusedLogin(): TransportException
    {
        return new TransportException(
            'Failed to authenticate on SMTP server with username "' . self::USERNAME . '" using the following authenticators: "LOGIN", "PLAIN".'
            . ' Authenticator "LOGIN" returned "Expected response code "235" but got code "535", with message "535 5.7.8 Error: authentication failed".".'
            . ' Authenticator "PLAIN" returned "Expected response code "235" but got code "535", with message "535 5.7.8 Error: authentication failed '
            . base64_encode(self::PASSWORD) . '".".',
            535,
        );
    }

    /**
     * Laravel 8 sends with SwiftMailer, which the check does not contact.
     */
    private function skipWithoutSymfonyMailer(): void
    {
        if (! class_exists(EsmtpTransport::class)) {
            $this->markTestSkipped('The SMTP connection is verified with Symfony Mailer, on Laravel 9 and later.');
        }
    }

    /**
     * For the tests that use the real transport of Symfony.
     */
    private function skipUnlessTheServerIsContacted(): void
    {
        $this->skipWithoutSymfonyMailer();

        if (! (new ReflectionMethod(EsmtpTransport::class, 'start'))->isPublic()) {
            $this->markTestSkipped('Symfony Mailer 6.0 keeps start() private: the server is not contacted.');
        }
    }

    private function assertStatus(Status $expected, Result $result): void
    {
        $this->assertSame($expected->value, $result->status->value);
    }

    private function assertNoCredentials(Result $result): void
    {
        $text = json_encode([$result->meta, $result->getNotificationMessage(), $result->getShortSummary()]);

        $this->assertIsString($text);

        foreach ([self::USERNAME, self::PASSWORD] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
            $this->assertStringNotContainsString(base64_encode($secret), $text);
        }
    }
}
