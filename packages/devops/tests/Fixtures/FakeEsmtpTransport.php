<?php

namespace Witify\Devops\Tests\Fixtures;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * An SMTP transport that opens no connection: start() succeeds, or throws the
 * exception a real server would cause.
 */
class FakeEsmtpTransport extends EsmtpTransport
{
    public int $startCount = 0;

    public int $stopCount = 0;

    public ?TransportExceptionInterface $exception = null;

    public ?float $timeoutAtStart = null;

    public function start(): void
    {
        $this->startCount++;

        $stream = $this->getStream();

        if ($stream instanceof SocketStream) {
            $this->timeoutAtStart = $stream->getTimeout();
        }

        if ($this->exception !== null) {
            throw $this->exception;
        }
    }

    public function stop(): void
    {
        $this->stopCount++;
    }
}
