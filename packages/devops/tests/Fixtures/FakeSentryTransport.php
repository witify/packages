<?php

namespace Witify\Devops\Tests\Fixtures;

use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * A Sentry transport that reaches nothing and answers the status the test chose, handing the event back as the SDK's
 * HttpTransport does.
 */
class FakeSentryTransport implements TransportInterface
{
    /** @var list<Event> */
    public array $sent = [];

    private ResultStatus $status;

    public function __construct(ResultStatus $status)
    {
        $this->status = $status;
    }

    public function send(Event $event): Result
    {
        $this->sent[] = $event;

        return new Result($this->status, $event);
    }

    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }
}
