<?php

namespace Witify\Devops\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Health\Enums\Status;
use Witify\Devops\Checks\FailedJobsCheck;
use Witify\Devops\Models\FailedJob;

class FailedJobsCheckTest extends TestCase
{
    private const APPLICATION_JOB_PAYLOAD = '{"displayName":"App\\\\Jobs\\\\SyncInvoiceJob"}';

    private const HEALTH_PROBE_PAYLOAD = '{"displayName":"Spatie\\\\Health\\\\Jobs\\\\HealthQueueJob"}';

    private const APPLICATION_JOB_NAMING_THE_PROBE_PAYLOAD = '{"displayName":"App\\\\Jobs\\\\SyncInvoiceJob","data":{"note":"Retry after Spatie\\\\Health\\\\Jobs\\\\HealthQueueJob"}}';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:00:00', 'UTC'));

        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    private function failJob(string $failedAt, string $payload = self::APPLICATION_JOB_PAYLOAD): void
    {
        FailedJob::query()->create([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => $payload,
            'exception' => 'Example failure',
            'failed_at' => Carbon::parse($failedAt, 'UTC'),
        ]);
    }

    public function test_it_counts_only_the_jobs_that_failed_in_the_last_24_hours(): void
    {
        $this->failJob('2026-08-05 13:59:59');
        $this->failJob('2026-08-05 14:00:00');
        $this->failJob('2026-08-06 13:00:00');

        $result = FailedJobsCheck::new()->run();

        $this->assertTrue($result->status->equals(Status::failed()));
        $this->assertSame(2, $result->meta[FailedJobsCheck::META_FAILED_JOBS_COUNT]);
        $this->assertSame(24, $result->meta[FailedJobsCheck::META_WINDOW_HOURS]);
        $this->assertSame('2 tâches de fond en échec dans les dernières 24 h', $result->notificationMessage);
    }

    public function test_it_recovers_when_the_only_failures_are_older_than_the_window(): void
    {
        $this->failJob('2026-06-01 17:00:00');
        $this->failJob('2026-08-05 13:00:00');

        $result = FailedJobsCheck::new()->run();

        $this->assertTrue($result->status->equals(Status::ok()));
        $this->assertSame([], $result->meta);
    }

    public function test_the_window_can_be_changed(): void
    {
        $this->failJob('2026-08-04 15:00:00');

        $this->assertTrue(FailedJobsCheck::new()->run()->status->equals(Status::ok()));

        $check = FailedJobsCheck::new()->failedInTheLastHours(48);
        $result = $check->run();

        $this->assertTrue($result->status->equals(Status::failed()));
        $this->assertSame(48, $result->meta[FailedJobsCheck::META_WINDOW_HOURS]);
        $this->assertSame('1 tâche de fond en échec dans les dernières 48 h', $result->notificationMessage);
        $this->assertSame('No failed background jobs in the last 48 h', $check->clientLabel()->en);
    }

    public function test_it_ignores_the_failed_probes_of_the_queue_check(): void
    {
        $this->failJob('2026-08-06 13:30:00', self::HEALTH_PROBE_PAYLOAD);

        $this->assertTrue(FailedJobsCheck::new()->run()->status->equals(Status::ok()));

        $this->failJob('2026-08-06 13:40:00');

        $result = FailedJobsCheck::new()->run();

        $this->assertTrue($result->status->equals(Status::failed()));
        $this->assertSame(1, $result->meta[FailedJobsCheck::META_FAILED_JOBS_COUNT]);
    }

    public function test_an_application_job_that_names_the_probe_in_its_data_is_counted(): void
    {
        $this->failJob('2026-08-06 13:30:00', self::APPLICATION_JOB_NAMING_THE_PROBE_PAYLOAD);
        $this->failJob('2026-08-06 13:35:00', self::HEALTH_PROBE_PAYLOAD);

        $result = FailedJobsCheck::new()->run();

        $this->assertTrue($result->status->equals(Status::failed()));
        $this->assertSame(1, $result->meta[FailedJobsCheck::META_FAILED_JOBS_COUNT]);
    }
}
