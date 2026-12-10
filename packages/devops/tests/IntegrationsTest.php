<?php

namespace Witify\Devops\Tests;

use Witify\Devops\Actions\GetIntegrationsAction;
use Witify\Devops\Integrations;

class IntegrationsTest extends TestCase
{
    private const S3_DISK = [
        'driver' => 's3',
        'key' => 'access-key',
        'secret' => 'secret-key',
        'region' => 'ca-central-1',
        'bucket' => 'bucket-name',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Integrations::flush();

        // A deployment with nothing connected.
        config()->set([
            'sentry.dsn' => null,
            'devops.sentry_dsn' => null,
            'devops.sentry_additional_dsns' => [],
            'devops.token' => null,
            'devops.backup_disk' => 'backup',
            'devops.storage_disks' => null,
            'mail.default' => 'log',
            'queue.default' => 'sync',
            'broadcasting.default' => 'log',
            'filesystems.default' => 'local',
            'filesystems.private' => null,
            'filesystems.brand' => null,
            'filesystems.disks.backup' => null,
            'ai' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Integrations::flush();

        parent::tearDown();
    }

    public function test_it_reports_every_detected_integration_as_not_configured_on_a_bare_deployment(): void
    {
        $this->assertSame([
            GetIntegrationsAction::SENTRY_BACKEND => false,
            GetIntegrationsAction::SENTRY_FRONTEND => false,
            GetIntegrationsAction::MAIL => false,
            GetIntegrationsAction::PORTAL_TOKEN => false,
            GetIntegrationsAction::BACKUPS => false,
            GetIntegrationsAction::OBJECT_STORAGE => false,
            GetIntegrationsAction::QUEUE_WORKER => false,
            GetIntegrationsAction::REALTIME => false,
        ], $this->integrations());
    }

    public function test_it_reports_every_integration_whose_configuration_is_filled(): void
    {
        config()->set([
            'devops.sentry_dsn' => 'https://public-key@organization.ingest.sentry.io/123456',
            'devops.sentry_additional_dsns' => ['https://frontend-key@organization.ingest.sentry.io/654321'],
            'devops.token' => 'portal-token',
            'mail.default' => 'smtp',
            'queue.default' => 'database',
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => 'app-key', 'secret' => 'app-secret', 'app_id' => 'app-id'],
            'filesystems.default' => 's3',
            'filesystems.disks.s3' => self::S3_DISK,
            'filesystems.disks.backup' => self::S3_DISK,
            'ai' => ['default' => 'anthropic', 'providers' => ['anthropic' => ['key' => 'provider-key']]],
        ]);

        $this->assertSame([
            GetIntegrationsAction::SENTRY_BACKEND => true,
            GetIntegrationsAction::SENTRY_FRONTEND => true,
            GetIntegrationsAction::MAIL => true,
            GetIntegrationsAction::PORTAL_TOKEN => true,
            GetIntegrationsAction::BACKUPS => true,
            GetIntegrationsAction::OBJECT_STORAGE => true,
            GetIntegrationsAction::QUEUE_WORKER => true,
            GetIntegrationsAction::REALTIME => true,
            GetIntegrationsAction::AI_PROVIDER => true,
        ], $this->integrations());
    }

    public function test_the_server_sentry_reads_the_configuration_of_sentry_laravel_too(): void
    {
        config()->set('sentry.dsn', 'https://public-key@organization.ingest.sentry.io/123456');

        $this->assertTrue($this->integrations()[GetIntegrationsAction::SENTRY_BACKEND]);
    }

    public function test_an_s3_backup_disk_needs_its_region_and_bucket_and_never_half_a_key_pair(): void
    {
        foreach (['key', 'secret', 'region', 'bucket'] as $missing) {
            config()->set('filesystems.disks.backup', array_merge(self::S3_DISK, [$missing => '']));

            $this->assertFalse($this->integrations()[GetIntegrationsAction::BACKUPS], "Without its {$missing}");
        }
    }

    public function test_an_s3_backup_disk_may_take_its_credentials_from_elsewhere_than_static_keys(): void
    {
        // An IAM role or the SDK's own chain: neither key nor secret.
        config()->set('filesystems.disks.backup', array_merge(self::S3_DISK, ['key' => null, 'secret' => null]));

        $this->assertTrue($this->integrations()[GetIntegrationsAction::BACKUPS]);

        // The disk's own credentials provider.
        config()->set('filesystems.disks.backup', ['driver' => 's3', 'credentials' => 'instance', 'region' => 'ca-central-1', 'bucket' => 'bucket-name']);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::BACKUPS]);

        // No bucket: nothing to write to, whoever signs the requests.
        config()->set('filesystems.disks.backup', ['driver' => 's3', 'credentials' => 'instance', 'region' => 'ca-central-1']);

        $this->assertFalse($this->integrations()[GetIntegrationsAction::BACKUPS]);
    }

    public function test_a_backup_disk_of_another_driver_is_configured_once_declared(): void
    {
        config()->set('filesystems.disks.backup', ['driver' => 'local', 'root' => storage_path('backups')]);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::BACKUPS]);
    }

    public function test_the_object_storage_reads_the_disks_the_application_names(): void
    {
        config()->set('filesystems.disks.uploads', self::S3_DISK);

        $this->assertFalse($this->integrations()[GetIntegrationsAction::OBJECT_STORAGE]);

        config()->set('devops.storage_disks', ['uploads']);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::OBJECT_STORAGE]);
    }

    public function test_the_object_storage_reads_the_private_disk_by_default(): void
    {
        config()->set([
            'filesystems.private' => 'documents',
            'filesystems.disks.documents' => self::S3_DISK,
        ]);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::OBJECT_STORAGE]);
    }

    public function test_the_realtime_needs_a_broadcaster_a_browser_reaches_and_its_credentials(): void
    {
        config()->set('broadcasting.default', 'pusher');
        config()->set('broadcasting.connections.pusher', ['driver' => 'pusher', 'key' => 'app-key', 'secret' => '', 'app_id' => 'app-id']);

        $this->assertFalse($this->integrations()[GetIntegrationsAction::REALTIME]);

        config()->set('broadcasting.connections.pusher.secret', 'app-secret');

        $this->assertTrue($this->integrations()[GetIntegrationsAction::REALTIME]);

        config()->set('broadcasting.default', 'ably');
        config()->set('broadcasting.connections.ably', ['driver' => 'ably', 'key' => 'ably-key']);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::REALTIME]);
    }

    public function test_the_realtime_reads_the_driver_of_the_connection_whatever_its_name(): void
    {
        config()->set('broadcasting.default', 'websockets');
        config()->set('broadcasting.connections.websockets', ['driver' => 'pusher', 'key' => 'app-key', 'secret' => 'app-secret', 'app_id' => 'app-id']);

        $this->assertTrue($this->integrations()[GetIntegrationsAction::REALTIME]);

        // A connection named after a broadcaster whose driver is none a browser reaches.
        config()->set('broadcasting.default', 'pusher');
        config()->set('broadcasting.connections.pusher', ['driver' => 'log', 'key' => 'app-key', 'secret' => 'app-secret', 'app_id' => 'app-id']);

        $this->assertFalse($this->integrations()[GetIntegrationsAction::REALTIME]);

        // A default that names no connection.
        config()->set('broadcasting.default', 'missing');

        $this->assertFalse($this->integrations()[GetIntegrationsAction::REALTIME]);
    }

    public function test_the_ai_provider_shows_only_with_an_ai_configuration(): void
    {
        $this->assertArrayNotHasKey(GetIntegrationsAction::AI_PROVIDER, $this->integrations());

        config()->set('ai', ['default' => 'openai', 'providers' => ['openai' => ['key' => '']]]);

        $this->assertFalse($this->integrations()[GetIntegrationsAction::AI_PROVIDER]);
    }

    public function test_an_application_adds_replaces_and_hides_integrations(): void
    {
        config()->set('services.stripe.secret', 'stripe-secret');

        Integrations::register('stripe', 'Stripe', fn (): bool => config('services.stripe.secret') !== null, 'STRIPE_SECRET');
        Integrations::register(GetIntegrationsAction::MAIL, 'Postmark', fn (): bool => true);
        Integrations::forget(GetIntegrationsAction::REALTIME);

        $integrations = $this->integrations();

        $this->assertTrue($integrations['stripe']);
        $this->assertTrue($integrations[GetIntegrationsAction::MAIL]);
        $this->assertArrayNotHasKey(GetIntegrationsAction::REALTIME, $integrations);

        $labels = [];

        foreach (app(GetIntegrationsAction::class)->handle() as $integration) {
            $labels[$integration->key] = $integration->label;
        }

        $this->assertSame('Stripe', $labels['stripe']);
        $this->assertSame('Postmark', $labels[GetIntegrationsAction::MAIL]);
    }

    public function test_the_console_lists_the_integrations_and_never_a_value(): void
    {
        config()->set([
            'devops.token' => 'portal-token-value',
            'filesystems.disks.backup' => self::S3_DISK,
        ]);

        Integrations::register('stripe', 'Stripe', fn (): bool => false, 'STRIPE_SECRET');

        $this->get('/devops')
            ->assertOk()
            ->assertSee('Integrations')
            ->assertSee('data-integration="portal_token" data-configured="true"', false)
            ->assertSee('data-integration="backups" data-configured="true"', false)
            ->assertSee('data-integration="mail" data-configured="false"', false)
            ->assertSee('data-integration="stripe" data-configured="false"', false)
            ->assertSee('Witify portal')
            ->assertSee('STRIPE_SECRET')
            ->assertDontSee('portal-token-value')
            ->assertDontSee('secret-key')
            ->assertDontSee('access-key');
    }

    public function test_the_console_translates_the_integrations(): void
    {
        app()->setLocale('fr');

        $this->get('/devops')
            ->assertOk()
            ->assertSee('Intégrations')
            ->assertSee('Envoi des courriels')
            ->assertSee('À configurer');
    }

    /**
     * @return array<string, bool>
     */
    private function integrations(): array
    {
        $integrations = [];

        foreach (app(GetIntegrationsAction::class)->handle() as $integration) {
            $integrations[$integration->key] = $integration->configured;
        }

        return $integrations;
    }
}
