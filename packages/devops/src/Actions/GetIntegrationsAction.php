<?php

namespace Witify\Devops\Actions;

use Witify\Devops\Integrations;
use Witify\Devops\ValueObjects\IntegrationData;

/**
 * Lists the outside services the deployment may be connected to, each with
 * whether its configuration is filled. Read from the configuration at run
 * time, never from the environment, so a cached configuration answers the
 * same. The answer is a boolean: never a key, a DSN or an address.
 *
 * The detected integrations are those every Laravel application has. An
 * application adds its own, or hides one, with Witify\Devops\Integrations.
 */
class GetIntegrationsAction
{
    public const SENTRY_BACKEND = 'sentry_backend';

    public const SENTRY_FRONTEND = 'sentry_frontend';

    public const MAIL = 'mail';

    public const PORTAL_TOKEN = 'portal_token';

    public const BACKUPS = 'backups';

    public const OBJECT_STORAGE = 'object_storage';

    public const QUEUE_WORKER = 'queue_worker';

    public const REALTIME = 'realtime';

    public const AI_PROVIDER = 'ai_provider';

    private const DETECTED = [
        self::SENTRY_BACKEND,
        self::SENTRY_FRONTEND,
        self::MAIL,
        self::PORTAL_TOKEN,
        self::BACKUPS,
        self::OBJECT_STORAGE,
        self::QUEUE_WORKER,
        self::REALTIME,
        self::AI_PROVIDER,
    ];

    /** The settings an S3 client cannot work without, whatever gives it its credentials. */
    private const S3_REQUIRED = ['region', 'bucket'];

    /** The drivers of the broadcasters a browser connects to, with the credentials each needs. */
    private const BROADCASTERS = ['reverb', 'pusher', 'ably'];

    /**
     * @return list<IntegrationData>
     */
    public function handle(): array
    {
        $integrations = [];

        foreach (self::DETECTED as $key) {
            $configured = $this->detect($key);

            if ($configured !== null) {
                $integrations[$key] = new IntegrationData(
                    $key,
                    (string) __("devops::console.integrations.items.{$key}.label"),
                    $configured,
                    (string) __("devops::console.integrations.items.{$key}.hint"),
                );
            }
        }

        foreach (Integrations::registered() as $key => $integration) {
            $integrations[$key] = new IntegrationData(
                $key,
                $integration['label'],
                (bool) ($integration['configured'])(),
                $integration['hint'],
            );
        }

        foreach (array_keys($integrations) as $key) {
            if (Integrations::isForgotten($key)) {
                unset($integrations[$key]);
            }
        }

        return array_values($integrations);
    }

    /**
     * Whether the integration is configured, or null when the application has
     * no such integration to show (the AI provider without an `ai` config).
     */
    private function detect(string $key): ?bool
    {
        switch ($key) {
            case self::SENTRY_BACKEND:
                return $this->filled(config('devops.sentry_dsn')) || $this->filled(config('sentry.dsn'));
            case self::SENTRY_FRONTEND:
                return array_filter((array) config('devops.sentry_additional_dsns', []), fn ($dsn): bool => $this->filled($dsn)) !== [];
            case self::MAIL:
                return $this->filled(config('mail.default')) && ! in_array(config('mail.default'), ['log', 'array'], true);
            case self::PORTAL_TOKEN:
                return $this->filled(config('devops.token'));
            case self::BACKUPS:
                return $this->diskIsConfigured(config('devops.backup_disk'));
            case self::OBJECT_STORAGE:
                return $this->usesObjectStorage();
            case self::QUEUE_WORKER:
                return $this->filled(config('queue.default')) && config('queue.default') !== 'sync';
            case self::REALTIME:
                return $this->realtimeIsConfigured();
            case self::AI_PROVIDER:
                return $this->aiProviderHasKey();
            default:
                return null;
        }
    }

    /**
     * Whether the disk exists and, for an S3 disk, has what its client needs:
     * a region and a bucket, and its key and secret together or neither. An S3
     * disk without static keys is one whose credentials come from elsewhere (an
     * IAM role, the `credentials` provider of the disk, the SDK's own chain),
     * which Laravel supports; a key without its secret is a mistake. A disk of
     * another driver (local, sftp) is configured as soon as it is declared.
     *
     * @param  mixed  $disk
     */
    private function diskIsConfigured($disk): bool
    {
        if (! $this->filled($disk)) {
            return false;
        }

        $config = config("filesystems.disks.{$disk}");

        if (! is_array($config) || ! $this->filled($config['driver'] ?? null)) {
            return false;
        }

        if ($config['driver'] !== 's3') {
            return true;
        }

        foreach (self::S3_REQUIRED as $setting) {
            if (! $this->filled($config[$setting] ?? null)) {
                return false;
            }
        }

        return $this->filled($config['key'] ?? null) === $this->filled($config['secret'] ?? null);
    }

    /**
     * Whether a disk that holds the application's files is an S3 disk: those of
     * `devops.storage_disks`, or the default disk and the `private` and `brand`
     * disks an application may name in config/filesystems.php.
     */
    private function usesObjectStorage(): bool
    {
        $disks = config('devops.storage_disks');

        if (! is_array($disks)) {
            $disks = [config('filesystems.default'), config('filesystems.private'), config('filesystems.brand')];
        }

        foreach ($disks as $disk) {
            if ($this->filled($disk) && config("filesystems.disks.{$disk}.driver") === 's3') {
                return true;
            }
        }

        return false;
    }

    /**
     * Read from the driver of the default connection, as the Echo test does
     * (GetEchoClientConfigAction): a connection may have any name.
     */
    private function realtimeIsConfigured(): bool
    {
        $name = config('broadcasting.default');
        $connection = $this->filled($name) ? config("broadcasting.connections.{$name}") : null;
        $driver = is_array($connection) ? ($connection['driver'] ?? null) : null;

        if (! is_array($connection) || ! in_array($driver, self::BROADCASTERS, true)) {
            return false;
        }

        // Ably takes one key; Reverb and Pusher an application id, a key and a secret.
        $required = $driver === 'ably' ? ['key'] : ['key', 'secret', 'app_id'];

        foreach ($required as $setting) {
            if (! $this->filled($connection[$setting] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** Null without an `ai` configuration: the application has no AI package. */
    private function aiProviderHasKey(): ?bool
    {
        if (! is_array(config('ai'))) {
            return null;
        }

        $provider = config('ai.default');

        return $this->filled($provider) && $this->filled(config("ai.providers.{$provider}.key"));
    }

    /**
     * @param  mixed  $value
     */
    private function filled($value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
