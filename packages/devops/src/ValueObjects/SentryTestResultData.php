<?php

namespace Witify\Devops\ValueObjects;

/**
 * What became of the test exception the developer console sent to Sentry.
 */
final class SentryTestResultData
{
    /** Sentry accepted the event: its id is known. */
    public const SENT = 'sent';

    /** The SDK's own configuration dropped it before it left: a sample rate, an ignored exception, a before_send. */
    public const DROPPED = 'dropped';

    /** It left the SDK and Sentry did not accept it: a wrong DSN, a refusing project, a host out of reach, a limit. */
    public const NOT_DELIVERED = 'not_delivered';

    /** No DSN is set: there is nothing to test. */
    public const NOT_CONFIGURED = 'not_configured';

    public const OUTCOMES = [self::SENT, self::DROPPED, self::NOT_DELIVERED, self::NOT_CONFIGURED];

    public string $outcome;

    public ?string $eventId;

    public function __construct(string $outcome, ?string $eventId = null)
    {
        $this->outcome = $outcome;
        $this->eventId = $eventId;
    }

    public function wasSent(): bool
    {
        return $this->outcome === self::SENT;
    }

    /**
     * @return array{outcome: string, event_id: ?string}
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'event_id' => $this->eventId,
        ];
    }
}
