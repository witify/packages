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
use Throwable;
use Witify\Devops\ValueObjects\LocalizedTextData;
use Witify\Devops\ValueObjects\MailConnectionData;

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
 * contacted once per interval. A failed login is remembered for a shorter time,
 * because a server that refuses a login can take many seconds to answer.
 */
class MailCheck extends ClientFacingCheck
{
    public const LABEL_KEY = 'devops::health.mail.label';

    public const NOT_SENT_MESSAGE_KEY = 'devops::health.mail.not_sent';

    public const NOT_CONFIGURED_MESSAGE_KEY = 'devops::health.mail.not_configured';

    public const CONNECTION_FAILED_MESSAGE_KEY = 'devops::health.mail.connection_failed';

    public const META_MAILER = 'mailer';

    public const META_HOST = 'host';

    public const META_PORT = 'port';

    public const META_FAILURE = 'failure';

    public const META_REASON = 'reason';

    public const META_CODE = 'code';

    public const META_CONNECTION_CHECKED_AT = 'connection_checked_at';

    public const FAILURE_NOT_SENT = 'not_sent';

    public const FAILURE_NOT_CONFIGURED = 'not_configured';

    public const FAILURE_CONNECTION = 'connection_failed';

    public const CACHE_KEY_PREFIX = 'devops:mail-check:';

    private const MESSAGE_KEYS = [
        self::FAILURE_NOT_SENT => self::NOT_SENT_MESSAGE_KEY,
        self::FAILURE_NOT_CONFIGURED => self::NOT_CONFIGURED_MESSAGE_KEY,
        self::FAILURE_CONNECTION => self::CONNECTION_FAILED_MESSAGE_KEY,
    ];

    /**
     * Transports that record the emails instead of sending them.
     */
    private const RECORDING_TRANSPORTS = ['log', 'array'];

    /**
     * Transports that send through the mailers listed in their configuration.
     */
    private const GROUPING_TRANSPORTS = ['failover', 'roundrobin'];

    // Protected, not private: laravel-health serializes a check from its base
    // class, which does not see the private properties of a subclass.
    protected int $timeoutInSeconds = 5;

    protected int $connectionIntervalInMinutes = 15;

    protected int $failedConnectionIntervalInMinutes = 5;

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

    /**
     * Time a failed SMTP login is reported before the server is contacted
     * again. Zero contacts the server at every run.
     */
    public function retryFailedConnectionEveryMinutes(int $minutes): self
    {
        $this->failedConnectionIntervalInMinutes = $minutes;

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
        $meta = [self::META_MAILER => $mailer];

        // Laravel builds such a mailer until the memory runs out, which
        // nothing can catch.
        if ($this->listsItself($mailer)) {
            $meta[self::META_REASON] = "Mailer [{$mailer}] lists itself in its mailers.";

            return $this->failedResult(self::FAILURE_NOT_CONFIGURED, $meta);
        }

        if ($this->onlyRecords($mailer) && app()->environment('production')) {
            return $this->failedResult(self::FAILURE_NOT_SENT, $meta);
        }

        try {
            $transport = $this->transport($mailer);
        } catch (Throwable $exception) {
            // A driver that is not installed throws an Error, which
            // laravel-health does not catch: health:check would stop before
            // storing the result of any check.
            $meta[self::META_REASON] = $this->withoutSecrets($exception->getMessage(), $this->configuredSecrets($mailer));

            return $this->failedResult(self::FAILURE_NOT_CONFIGURED, $meta);
        }

        // SwiftMailer (Laravel 8) and the transports that are not SMTP are
        // not contacted: only the mailer type is verified.
        if (! $transport instanceof EsmtpTransport || ! $this->startIsPublic($transport)) {
            return Result::make()->ok()->shortSummary($mailer)->meta($meta);
        }

        $stream = $transport->getStream();
        $summary = $mailer;

        if ($stream instanceof SocketStream) {
            $meta[self::META_HOST] = $stream->getHost();
            $meta[self::META_PORT] = $stream->getPort();
            $summary = $stream->getHost() . ':' . $stream->getPort();
        }

        $cacheKey = self::CACHE_KEY_PREFIX . sha1($mailer . '|' . $summary . '|' . $this->credentialsFingerprint($transport));
        $connection = $this->rememberedConnection($cacheKey);

        if ($connection === null) {
            $connection = $this->verifyConnection($transport);
            $minutes = $this->minutesToRemember($connection);

            if ($minutes > 0) {
                Cache::put($cacheKey, $connection->toCache(), now()->addMinutes($minutes));
            }
        }

        $meta[self::META_CONNECTION_CHECKED_AT] = $connection->checkedAt;

        if ($connection->reason === null) {
            return Result::make()->ok()->shortSummary($summary)->meta($meta);
        }

        $meta[self::META_REASON] = $connection->reason;

        if ($connection->code !== null) {
            $meta[self::META_CODE] = $connection->code;
        }

        return $this->failedResult(self::FAILURE_CONNECTION, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function failedResult(string $failure, array $meta): Result
    {
        $message = $this->message($failure);
        $text = $message === null ? $failure : $message->fr;

        if (is_string($meta[self::META_REASON] ?? null)) {
            $text .= ' : ' . $meta[self::META_REASON];
        }

        return Result::make()
            ->failed($text)
            ->meta($meta + [self::META_FAILURE => $failure]);
    }

    /**
     * Whether the mailer records every email instead of sending it. A
     * failover or round robin mailer does when all its mailers do.
     */
    private function onlyRecords(string $mailer): bool
    {
        if (in_array($this->transportName($mailer), self::RECORDING_TRANSPORTS, true)) {
            return true;
        }

        $members = $this->members($mailer);

        foreach ($members as $member) {
            if (! $this->onlyRecords($member)) {
                return false;
            }
        }

        return $members !== [];
    }

    /**
     * Whether a failover or round robin mailer sends through itself, directly
     * or through one of its mailers.
     *
     * @param  list<string>  $ancestors
     */
    private function listsItself(string $mailer, array $ancestors = []): bool
    {
        if (in_array($mailer, $ancestors, true)) {
            return true;
        }

        $ancestors[] = $mailer;

        foreach ($this->members($mailer) as $member) {
            if ($this->listsItself($member, $ancestors)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The mailers a failover or round robin mailer sends through.
     *
     * @return list<string>
     */
    private function members(string $mailer): array
    {
        $members = config("mail.mailers.{$mailer}.mailers");

        if (! in_array($this->transportName($mailer), self::GROUPING_TRANSPORTS, true) || ! is_array($members)) {
            return [];
        }

        return array_values(array_filter($members, 'is_string'));
    }

    private function transportName(string $mailer): string
    {
        return (string) (config("mail.mailers.{$mailer}.transport") ?? $mailer);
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
     * Symfony Mailer 6.0, which Laravel 9 accepts, keeps start() private: the
     * server cannot be contacted without sending an email.
     */
    private function startIsPublic(EsmtpTransport $transport): bool
    {
        return (new ReflectionMethod($transport, 'start'))->isPublic();
    }

    /**
     * The outcome of the last contact with the server, while it is still
     * valid.
     */
    private function rememberedConnection(string $cacheKey): ?MailConnectionData
    {
        $connection = MailConnectionData::fromCache(Cache::get($cacheKey));

        if ($connection === null || $this->minutesToRemember($connection) <= 0) {
            return null;
        }

        return $connection;
    }

    private function minutesToRemember(MailConnectionData $connection): int
    {
        return $connection->failed()
            ? $this->failedConnectionIntervalInMinutes
            : $this->connectionIntervalInMinutes;
    }

    /**
     * Changes with the credentials, so that corrected ones are verified at
     * the next run instead of after the interval. Keyed with the application
     * key: the cache key reveals nothing about them.
     */
    private function credentialsFingerprint(EsmtpTransport $transport): string
    {
        return hash_hmac(
            'sha256',
            $transport->getUsername() . '|' . $transport->getPassword(),
            (string) config('app.key'),
        );
    }

    /**
     * Contacts the server and describes the outcome.
     */
    private function verifyConnection(EsmtpTransport $transport): MailConnectionData
    {
        $exception = $this->connectionError($transport);

        // Always read, which empties it: the conversation holds the
        // credentials and would follow the next email of this process.
        $conversation = $transport->getStream()->getDebug();

        $checkedAt = now()->utc()->format('Y-m-d\TH:i:s\Z');

        if ($exception === null) {
            return new MailConnectionData($checkedAt);
        }

        $reason = $exception->getMessage();
        $code = (int) $exception->getCode();
        $refusal = $code > 0 ? null : $this->refusedLogin($conversation);

        if ($refusal !== null) {
            $reason = 'Login refused by the SMTP server: "' . $refusal . '". ' . $reason;
            $code = (int) substr($refusal, 0, 3);
        }

        return new MailConnectionData(
            $checkedAt,
            $this->withoutSecrets($reason, [$transport->getUsername(), $transport->getPassword()]),
            $code > 0 ? $code : null,
        );
    }

    /**
     * Logs in with a short timeout and returns what went wrong, if anything.
     * The mailer of the application shares this transport, so its own timeout
     * is put back afterwards.
     */
    private function connectionError(EsmtpTransport $transport): ?TransportExceptionInterface
    {
        $stream = $transport->getStream();

        if (! $stream instanceof SocketStream) {
            return $this->loginError($transport);
        }

        $previousTimeout = $stream->getTimeout();
        $stream->setTimeout((float) $this->timeoutInSeconds);

        try {
            return $this->loginError($transport);
        } finally {
            $stream->setTimeout($previousTimeout);
        }
    }

    /**
     * Connects, starts TLS and logs in, then disconnects. No email is sent.
     */
    private function loginError(EsmtpTransport $transport): ?TransportExceptionInterface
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
     * The answer of a server that refused the login, read from the SMTP
     * conversation.
     *
     * Symfony tries each login method in turn and only reports the refusals
     * when all of them answered. A server that slows down after a refusal, as
     * Postmark does, makes the next attempt time out: the error then says
     * "timed out" although the credentials were refused.
     */
    private function refusedLogin(string $conversation): ?string
    {
        $login = stripos($conversation, '> AUTH ');

        if ($login === false) {
            return null;
        }

        // Symfony Mailer 7 starts each line with a timestamp in brackets.
        if (preg_match('/^(?:\[[^\]]*\] )?< ([45]\d\d[ -].*?)\s*$/m', substr($conversation, $login), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * The credentials in the configuration of the mailer, for an error raised
     * before its transport exists.
     *
     * @return list<mixed>
     */
    private function configuredSecrets(string $mailer): array
    {
        $config = config("mail.mailers.{$mailer}");

        if (! is_array($config)) {
            return [];
        }

        return [$config['username'] ?? null, $config['password'] ?? null];
    }

    /**
     * Symfony writes the username in its authentication error, and with
     * Postmark the username is the server token.
     *
     * @param  array<int, mixed>  $secrets
     */
    private function withoutSecrets(string $text, array $secrets): string
    {
        $hidden = [];

        foreach ($secrets as $secret) {
            if (is_string($secret) && $secret !== '') {
                $hidden[] = $secret;
                $hidden[] = base64_encode($secret);
            }
        }

        // Longest first, so a secret that contains another one is hidden whole.
        usort($hidden, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return str_replace($hidden, '***', $text);
    }

    private function message(string $failure): ?LocalizedTextData
    {
        if (! isset(self::MESSAGE_KEYS[$failure])) {
            return null;
        }

        return LocalizedTextData::fromTranslation(self::MESSAGE_KEYS[$failure]);
    }
}
