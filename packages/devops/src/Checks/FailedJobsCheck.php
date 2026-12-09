<?php

namespace Witify\Devops\Checks;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Spatie\Health\Checks\Result;
use Spatie\Health\Jobs\HealthQueueJob;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Witify\Devops\Models\FailedJob;
use Witify\Devops\ValueObjects\LocalizedTextData;

/**
 * Fails while a background job failed recently. An older failure stays in the
 * `failed_jobs` table for the developers, but no longer keeps the check red:
 * a check that never recovers hides the next failure.
 */
class FailedJobsCheck extends ClientFacingCheck
{
    public const LABEL_KEY = 'devops::health.failed_jobs.label';

    public const MESSAGE_KEY = 'devops::health.failed_jobs.message';

    public const META_FAILED_JOBS_COUNT = 'failed_jobs_count';

    public const META_WINDOW_HOURS = 'window_hours';

    public const DEFAULT_WINDOW_HOURS = 24;

    private const PAYLOAD_JOB_NAME = 'displayName';

    protected int $windowHours = self::DEFAULT_WINDOW_HOURS;

    /**
     * Count only the jobs that failed in the last given hours.
     */
    public function failedInTheLastHours(int $hours): self
    {
        $this->windowHours = $hours;

        return $this;
    }

    public function clientLabel(): LocalizedTextData
    {
        return LocalizedTextData::fromTranslation(self::LABEL_KEY, ['hours' => $this->windowHours]);
    }

    public function clientMessage(StoredCheckResult $result): LocalizedTextData
    {
        return $this->message(
            (int) ($result->meta[self::META_FAILED_JOBS_COUNT] ?? 0),
            (int) ($result->meta[self::META_WINDOW_HOURS] ?? $this->windowHours),
        );
    }

    public function run(): Result
    {
        $recentFailures = FailedJob::query()
            ->where('failed_at', '>=', Carbon::now()->subHours($this->windowHours));

        $failedJobCount = max(0, (clone $recentFailures)->count() - $this->failedProbeCount($recentFailures));

        if ($failedJobCount === 0) {
            return Result::make()->ok();
        }

        return Result::make()
            ->failed($this->message($failedJobCount, $this->windowHours)->fr)
            ->meta([
                self::META_FAILED_JOBS_COUNT => $failedJobCount,
                self::META_WINDOW_HOURS => $this->windowHours,
            ]);
    }

    /**
     * The probe of QueueCheck fails when no worker runs, which QueueCheck already
     * reports. SQL only narrows the rows: the name of the job decides, so an
     * application job that mentions the probe in its data is still counted.
     *
     * @param  Builder<FailedJob>  $recentFailures
     */
    private function failedProbeCount(Builder $recentFailures): int
    {
        $candidates = $recentFailures
            ->where('payload', 'like', '%' . class_basename(HealthQueueJob::class) . '%')
            ->select(['payload'])
            ->cursor();

        $failedProbeCount = 0;

        foreach ($candidates as $failedJob) {
            $payload = json_decode($failedJob->payload, true);

            if (is_array($payload) && ($payload[self::PAYLOAD_JOB_NAME] ?? null) === HealthQueueJob::class) {
                $failedProbeCount++;
            }
        }

        return $failedProbeCount;
    }

    private function message(int $failedJobCount, int $windowHours): LocalizedTextData
    {
        return LocalizedTextData::fromTranslationChoice(
            self::MESSAGE_KEY,
            $failedJobCount,
            ['count' => $failedJobCount, 'hours' => $windowHours],
        );
    }
}
