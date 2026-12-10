<?php

namespace Witify\Devops\Tests;

use Mockery;
use RuntimeException;
use Sentry\Client;
use Sentry\Options;
use Sentry\State\Hub;
use Sentry\Transport\ResultStatus;
use Witify\Devops\Actions\SendSentryTestEventAction;
use Witify\Devops\Tests\Fixtures\FakeSentryTransport;
use Witify\Devops\ValueObjects\SentryTestResultData;

class SentryTestEventTest extends TestCase
{
    private const DSN = 'https://public-key@organization.ingest.sentry.io/123456';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'sentry.dsn' => self::DSN,
            'devops.sentry_dsn' => self::DSN,
        ]);
    }

    public function test_an_event_sentry_accepts_is_sent_with_its_id(): void
    {
        $transport = $this->bindHub(ResultStatus::success());

        $result = app(SendSentryTestEventAction::class)->handle();

        $this->assertSame(SentryTestResultData::SENT, $result->outcome);
        $this->assertTrue($result->wasSent());
        $this->assertCount(1, $transport->sent);
        $this->assertSame((string) $transport->sent[0]->getId(), $result->eventId);
        $this->assertSame(SendSentryTestEventAction::MESSAGE, $transport->sent[0]->getExceptions()[0]->getValue());
    }

    public function test_an_event_sentry_refuses_is_not_delivered_even_though_the_client_returns_its_id(): void
    {
        foreach ([ResultStatus::failed(), ResultStatus::rateLimit(), ResultStatus::invalid(), ResultStatus::unknown()] as $status) {
            $transport = $this->bindHub($status);

            $result = app(SendSentryTestEventAction::class)->handle();

            $this->assertSame(SentryTestResultData::NOT_DELIVERED, $result->outcome, "With the status {$status}");
            $this->assertNull($result->eventId);
            $this->assertCount(1, $transport->sent);
        }
    }

    public function test_an_event_the_configuration_of_the_sdk_drops_never_reaches_the_transport(): void
    {
        $transport = $this->bindHub(ResultStatus::success(), ['sample_rate' => 0.0]);

        $result = app(SendSentryTestEventAction::class)->handle();

        $this->assertSame(SentryTestResultData::DROPPED, $result->outcome);
        $this->assertNull($result->eventId);
        $this->assertSame([], $transport->sent);
    }

    public function test_the_test_leaves_the_client_of_the_hub_in_place(): void
    {
        $this->bindHub(ResultStatus::success());

        $hub = app('sentry');
        $client = $hub->getClient();

        app(SendSentryTestEventAction::class)->handle();

        $this->assertSame($client, $hub->getClient());
    }

    public function test_nothing_is_sent_without_a_dsn(): void
    {
        config()->set(['sentry.dsn' => null, 'devops.sentry_dsn' => null]);

        $transport = new FakeSentryTransport(ResultStatus::success());

        $this->app->instance('sentry', new Hub(new Client(new Options, $transport)));

        $result = app(SendSentryTestEventAction::class)->handle();

        $this->assertSame(SentryTestResultData::NOT_CONFIGURED, $result->outcome);
        $this->assertSame([], $transport->sent);
    }

    public function test_a_binding_that_is_not_the_hub_of_the_sdk_is_judged_on_its_event_id(): void
    {
        $sentry = Mockery::mock();
        $sentry->shouldReceive('captureException')
            ->twice()
            ->with(Mockery::type(RuntimeException::class))
            ->andReturn('0a3e56e2be084ab5889c445f62b05172', null);

        $this->app->instance('sentry', $sentry);

        $sent = app(SendSentryTestEventAction::class)->handle();
        $dropped = app(SendSentryTestEventAction::class)->handle();

        $this->assertSame(SentryTestResultData::SENT, $sent->outcome);
        $this->assertSame('0a3e56e2be084ab5889c445f62b05172', $sent->eventId);
        $this->assertSame(SentryTestResultData::DROPPED, $dropped->outcome);
    }

    public function test_the_console_tells_what_became_of_the_test_exception(): void
    {
        $outcomes = [
            'sent' => [ResultStatus::success(), [], 'Test exception sent to Sentry'],
            'not_delivered' => [ResultStatus::failed(), [], 'Sentry did not accept the test exception'],
            'dropped' => [ResultStatus::success(), ['sample_rate' => 0.0], 'Sentry did not send the test exception'],
        ];

        foreach ($outcomes as $outcome => [$status, $options, $message]) {
            $this->bindHub($status, $options);

            $this->post('/devops/sentry-test')->assertRedirect(url('/devops'));

            $this->get('/devops')
                ->assertOk()
                ->assertSee('data-sentry-outcome="' . $outcome . '"', false)
                ->assertSee($message);
        }

        // The outcome is flashed: the next visit shows none.
        $this->get('/devops')->assertOk()->assertDontSee('data-sentry-outcome', false);
    }

    public function test_the_console_tells_when_sentry_has_no_dsn(): void
    {
        config()->set(['sentry.dsn' => null, 'devops.sentry_dsn' => null]);

        $this->app->instance('sentry', new Hub(new Client(new Options, new FakeSentryTransport(ResultStatus::success()))));

        $this->post('/devops/sentry-test')->assertRedirect(url('/devops'));

        $this->get('/devops')
            ->assertOk()
            ->assertSee('data-sentry-outcome="not_configured"', false)
            ->assertSee('set SENTRY_LARAVEL_DSN');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function bindHub(ResultStatus $status, array $options = []): FakeSentryTransport
    {
        $transport = new FakeSentryTransport($status);

        $this->app->instance('sentry', new Hub(new Client(
            new Options(array_merge(['dsn' => self::DSN, 'default_integrations' => false], $options)),
            $transport
        )));

        return $transport;
    }
}
