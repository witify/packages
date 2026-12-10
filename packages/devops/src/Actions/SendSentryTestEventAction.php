<?php

namespace Witify\Devops\Actions;

use RuntimeException;
use Sentry\Client;
use Sentry\ClientInterface;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\TransportInterface;
use Witify\Devops\Support\RecordingSentryTransport;
use Witify\Devops\ValueObjects\SentryTestResultData;

/**
 * Sends a test exception to the Sentry project of the application, from the
 * developer console: the proof that the DSN, the network and the project
 * accept an event. Writes nothing.
 *
 * The client's event id says neither when its configuration dropped the event
 * (a sample rate, an ignored exception, a before_send: no id) nor whether
 * Sentry accepted it: the SDK's HttpTransport hands the event back, so the
 * client returns its id, when Sentry or a proxy in front of it refuses it with
 * an empty body (a 403, a 429, a 5xx). So, with sentry/sentry 4, this one event
 * goes through a copy of the hub's client whose transport is the client's own,
 * wrapped to keep its answer (Support\RecordingSentryTransport), in a scope of
 * its own: not handed to the transport is dropped, a success is sent, anything
 * else (a failed request, a refusal, a rate limit) is not delivered.
 *
 * With an older SDK, or a `sentry` binding that is not the SDK's hub, the
 * transport cannot be read: the event id alone decides, sent with one and
 * dropped without.
 */
class SendSentryTestEventAction
{
    /** The message of the test exception, as it shows in Sentry. */
    public const MESSAGE = '[Sentry Test] Test exception sent from the developer console.';

    public static function isAvailable(): bool
    {
        return app()->bound('sentry');
    }

    public function handle(): SentryTestResultData
    {
        $hub = app('sentry');

        if (! $this->hasDsn($hub)) {
            return new SentryTestResultData(SentryTestResultData::NOT_CONFIGURED);
        }

        if (! $this->canReadTheTransport($hub)) {
            return $this->fromEventId($hub->captureException(new RuntimeException(self::MESSAGE)));
        }

        /** @var HubInterface $hub */
        $client = $hub->getClient();

        // A DSN in the configuration and no client: the hub was not set up with it (a cached configuration, a hub
        // replaced), so nothing can leave.
        if ($client === null) {
            return new SentryTestResultData(SentryTestResultData::NOT_DELIVERED);
        }

        $inner = $this->transportOf($client);

        // A client of the application's own, which does not give its transport: its event id alone decides.
        if ($inner === null) {
            return $this->fromEventId($hub->captureException(new RuntimeException(self::MESSAGE)));
        }

        $transport = new RecordingSentryTransport($inner);

        $hub->pushScope();

        try {
            $hub->bindClient(new Client(
                $client->getOptions(),
                $transport,
                $this->read($client, 'getSdkIdentifier'),
                $this->read($client, 'getSdkVersion'),
            ));
            $eventId = $hub->captureException(new RuntimeException(self::MESSAGE));
        } finally {
            $hub->popScope();
        }

        if ($eventId !== null && $transport->delivered()) {
            return new SentryTestResultData(SentryTestResultData::SENT, (string) $eventId);
        }

        return new SentryTestResultData($transport->called ? SentryTestResultData::NOT_DELIVERED : SentryTestResultData::DROPPED);
    }

    /**
     * The DSN of the application's configuration (config/sentry.php of sentry-laravel, or the one this package
     * reports to the portal), else the one the client of the hub was built with.
     *
     * @param  mixed  $hub
     */
    private function hasDsn($hub): bool
    {
        foreach ([config('sentry.dsn'), config('devops.sentry_dsn')] as $dsn) {
            if (is_string($dsn) && trim($dsn) !== '') {
                return true;
            }
        }

        if (! is_object($hub) || ! method_exists($hub, 'getClient')) {
            return false;
        }

        $client = $hub->getClient();

        return is_object($client) && method_exists($client, 'getOptions') && $client->getOptions()->getDsn() !== null;
    }

    /**
     * Whether the binding is the hub of an SDK whose transport answers a Result (sentry/sentry 4).
     *
     * @param  mixed  $hub
     */
    private function canReadTheTransport($hub): bool
    {
        return $hub instanceof HubInterface
            && interface_exists(TransportInterface::class)
            && class_exists(Result::class);
    }

    /**
     * The transport of the client. The SDK's own client gives it; the interface does not ask for it, so a client of
     * another class may not.
     */
    private function transportOf(ClientInterface $client): ?TransportInterface
    {
        if (! method_exists($client, 'getTransport')) {
            return null;
        }

        $transport = $client->getTransport();

        return $transport instanceof TransportInterface ? $transport : null;
    }

    /** The SDK name or version the client reports to Sentry, so the copy reports the same. */
    private function read(ClientInterface $client, string $getter): ?string
    {
        if (! method_exists($client, $getter)) {
            return null;
        }

        $value = $client->{$getter}();

        return is_string($value) ? $value : null;
    }

    /**
     * @param  mixed  $eventId
     */
    private function fromEventId($eventId): SentryTestResultData
    {
        if ($eventId === null || (string) $eventId === '') {
            return new SentryTestResultData(SentryTestResultData::DROPPED);
        }

        return new SentryTestResultData(SentryTestResultData::SENT, (string) $eventId);
    }
}
