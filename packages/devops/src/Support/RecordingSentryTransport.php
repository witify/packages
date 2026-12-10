<?php

namespace Witify\Devops\Support;

use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * A Sentry transport that sends through another one and keeps what it
 * answered, for the test event of the developer console
 * (Actions\SendSentryTestEventAction).
 *
 * The client's own answer, an event id, cannot tell a delivery from a
 * refusal: the SDK's HttpTransport answers a failed status when Sentry, or a
 * proxy in front of it, refuses the event with an empty body, and the client
 * then returns its id as if it was sent. The status of the transport's Result
 * is the one answer that says so.
 *
 * Written for the transport of sentry/sentry 4. The action loads this class
 * only when that interface is installed: with an older SDK it is never read.
 */
final class RecordingSentryTransport implements TransportInterface
{
    /** Whether the client handed the event to the transport: false when its configuration dropped it before. */
    public bool $called = false;

    /** What the inner transport answered; null while it was not called, or when it threw. */
    public ?Result $result = null;

    private TransportInterface $transport;

    public function __construct(TransportInterface $transport)
    {
        $this->transport = $transport;
    }

    public function send(Event $event): Result
    {
        $this->called = true;
        $this->result = $this->transport->send($event);

        return $this->result;
    }

    public function close(?int $timeout = null): Result
    {
        return $this->transport->close($timeout);
    }

    /** Whether Sentry accepted the event: the transport answered success (a 2xx). */
    public function delivered(): bool
    {
        return $this->result !== null && (string) $this->result->getStatus() === (string) ResultStatus::success();
    }
}
