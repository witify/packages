<?php

namespace Witify\Devops\Checks;

use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Witify\Devops\ValueObjects\LocalizedTextData;

/**
 * Detects an application that does not send its emails.
 *
 * In production, a default mailer that only records the emails (log, array)
 * fails. For an SMTP mailer, the check connects, starts TLS and logs in, then
 * disconnects: no email is sent.
 *
 * The check runs every minute like the others, because a check that
 * laravel-health skips is stored as "skipped" and would hide a failure from
 * the portal. A successful login is remembered instead, so the SMTP server is
 * contacted once per interval. A failed login is tried again at the next run.
 */
class MailCheck extends ClientFacingCheck
{
    public const LABEL_KEY = 'devops::health.mail.label';

    public const NOT_SENT_MESSAGE_KEY = 'devops::health.mail.not_sent';

    public const CONNECTION_FAILED_MESSAGE_KEY = 'devops::health.mail.connection_failed';

    public const META_MAILER = 'mailer';

    public const META_HOST = 'host';

    public const META_PORT = 'port';

    public const META_FAILURE = 'failure';

    public const META_REASON = 'reason';

    public const META_CODE = 'code';

    public const META_CONNECTION_CHECKED_AT = 'connection_checked_at';

    public const FAILURE_NOT_SENT = 'not_sent';

    public const FAILURE_CONNECTION = 'connection_failed';

    public const CACHE_KEY_PREFIX = 'devops:mail-check:';

    /**
     * Transports that record the emails instead of sending them.
     */
    private const RECORDING_TRANSPORTS = ['log', 'array'];

    private int $timeoutInSeconds = 5;

    private int $connectionIntervalInMinutes = 15;

    /**
     * Longest time the SMTP server gets to answer, so that a slow server does
     * not block health:check.
     */
    public function timeoutInSeconds(int $seconds): self
    {
        $this->timeoutInSeconds = $seconds;

        return $this;
    }

    /**
     * Time a successful SMTP login stays valid before the server is contacted
     * again. Zero contacts the server at every run.
     */
    public function checkConnectionEveryMinutes(int $minutes): self
    {
        $this->connectionIntervalInMinutes = $minutes;

        return $this;
    }

    public function clientLabel(): LocalizedTextData
    {
        return LocalizedTextData::fromTranslation(self::LABEL_KEY);
    }

    public function clientMessage(StoredCheckResult $result): ?LocalizedTextData
    {
        $failure = $result->meta[self::META_FAILURE] ?? null;

        if ($result->status !== Status::failed()->value || ! is_string($failure)) {
            return null;
        }

        return $this->message($failure);
    }

    public function run(): Result
    {
        $mailer = (string) config('mail.default');
        $transportName = (string) (config("mail.mailers.{$mailer}.transport") ?? $mailer);
        $meta = [self::META_MAILER => $mailer];

        if (in_array($transportName, self::RECORDING_TRANSPORTS, true) && app()->environment('production')) {
            return Result::make()
                ->failed($this->message(self::FAILURE_NOT_SENT)->fr)
                ->meta($meta + [self::META_FAILURE => self::FAILURE_NOT_SENT]);
        }

        $transport = $this->transport($mailer);

        // SwiftMailer (Laravel 8) and the transports that are not SMTP are
        // not contacted: only the mailer type is verified.
        if (! $transport instanceof EsmtpTransport || ! $this->canConnect($transport)) {
            return Result::make()->ok()->shortSummary($mailer)->meta($meta);
        }

        $stream = $transport->getStream();

        if ($stream instanceof SocketStream) {
            $meta[self::META_HOST] = $stream->getHost();
            $meta[self::META_PORT] = $stream->getPort();
        }

        $server = isset($meta[self::META_HOST]) ? "{$meta[self::META_HOST]}:{$meta[self::META_PORT]}" : $mailer;
        $cacheKey = self::CACHE_KEY_PREFIX . sha1($mailer . '|' . $server);
        $checkedAt = $this->connectionIntervalInMinutes > 0 ? Cache::get($cacheKey) : null;

        if (! is_string($checkedAt)) {
            $exception = $this->connect($transport);

            if ($exception !== null) {
                Cache::forget($cacheKey);

                $reason = $this->withoutCredentials($exception->getMessage(), $transport);
                $meta[self::META_FAILURE] = self::FAILURE_CONNECTION;
                $meta[self::META_REASON] = $reason;

                if ($exception->getCode() > 0) {
                    $meta[self::META_CODE] = $exception->getCode();
                }

                return Result::make()
                    ->failed($this->message(self::FAILURE_CONNECTION)->fr . ' : ' . $reason)
                    ->meta($meta);
            }

            $checkedAt = now()->utc()->format('Y-m-d\TH:i:s\Z');

            if ($this->connectionIntervalInMinutes > 0) {
                Cache::put($cacheKey, $checkedAt, now()->addMinutes($this->connectionIntervalInMinutes));
            }
        }

        return Result::make()
            ->ok()
            ->shortSummary($server)
            ->meta($meta + [self::META_CONNECTION_CHECKED_AT => $checkedAt]);
    }

    /**
     * The Symfony transport of the mailer, null on Laravel 8 (SwiftMailer).
     */
    private function transport(string $mailer): ?object
    {
        $instance = app('mail.manager')->mailer($mailer);

        if (! method_exists($instance, 'getSymfonyTransport')) {
            return null;
        }

        return $instance->getSymfonyTransport();
    }

    /**
     * Symfony Mailer 6.0, which Laravel 9 accepts, keeps start() private.
     */
    private function canConnect(EsmtpTransport $transport): bool
    {
        return (new ReflectionMethod($transport, 'start'))->isPublic();
    }

    /**
     * Connects with a short timeout. The mailer of the application shares
     * this transport, so its own timeout is put back afterwards.
     */
    private function connect(EsmtpTransport $transport): ?TransportExceptionInterface
    {
        $stream = $transport->getStream();

        if (! $stream instanceof SocketStream) {
            return $this->login($transport);
        }

        $previousTimeout = $stream->getTimeout();
        $stream->setTimeout((float) $this->timeoutInSeconds);

        try {
            return $this->login($transport);
        } finally {
            $stream->setTimeout($previousTimeout);
        }
    }

    /**
     * Connects, starts TLS and logs in, then disconnects. No email is sent.
     */
    private function login(EsmtpTransport $transport): ?TransportExceptionInterface
    {
        try {
            $transport->start();

            return null;
        } catch (TransportExceptionInterface $exception) {
            return $exception;
        } finally {
            $transport->stop();
        }
    }

    /**
     * Symfony writes the username in its authentication error, and with
     * Postmark the username is the server token.
     */
    private function withoutCredentials(string $text, EsmtpTransport $transport): string
    {
        $secrets = [];

        foreach ([$transport->getUsername(), $transport->getPassword()] as $secret) {
            if ($secret !== '') {
                $secrets[] = $secret;
                $secrets[] = base64_encode($secret);
            }
        }

        // Longest first, so a secret that contains another one is hidden whole.
        usort($secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return str_replace($secrets, '***', $text);
    }

    private function message(string $failure): LocalizedTextData
    {
        return LocalizedTextData::fromTranslation(
            $failure === self::FAILURE_NOT_SENT
                ? self::NOT_SENT_MESSAGE_KEY
                : self::CONNECTION_FAILED_MESSAGE_KEY,
        );
    }
}
