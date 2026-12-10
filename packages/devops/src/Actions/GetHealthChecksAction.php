<?php

namespace Witify\Devops\Actions;

use Illuminate\Support\Facades\Lang;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Witify\Devops\ValueObjects\HealthCheckData;

/**
 * The checks of the latest health run, the worst first, for the developer
 * console: each with its status, the value it read and, when it did not pass,
 * the stored message and a hint that says what to do.
 */
class GetHealthChecksAction
{
    /** The order of the list: what needs a developer comes first. */
    public const STATUS_ORDER = ['crashed', 'failed', 'warning', 'ok', 'skipped'];

    private ResultStore $resultStore;

    public function __construct(ResultStore $resultStore)
    {
        $this->resultStore = $resultStore;
    }

    /**
     * @return list<HealthCheckData>
     */
    public function handle(): array
    {
        $latestResults = $this->resultStore->latestResults();

        if ($latestResults === null) {
            return [];
        }

        $checks = [];

        foreach ($latestResults->storedCheckResults as $position => $result) {
            /** @var StoredCheckResult $result */
            $checks[] = [$this->rank($result->status), $position, $this->check($result)];
        }

        usort($checks, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn (array $entry): HealthCheckData => $entry[2], $checks);
    }

    private function check(StoredCheckResult $result): HealthCheckData
    {
        $passes = in_array($result->status, ['ok', 'skipped'], true);

        return new HealthCheckData(
            $result->name,
            $this->label($result),
            $result->status,
            $this->summary($result),
            $passes ? null : $this->filled($result->notificationMessage),
            $passes ? null : $this->hint($result->name),
        );
    }

    /** The package's translated label of a check it knows, else the label laravel-health stored. */
    private function label(StoredCheckResult $result): string
    {
        $key = "devops::console.health.checks.{$result->name}";

        if (Lang::has($key)) {
            return (string) __($key);
        }

        return $this->filled($result->label) ?? $result->name;
    }

    /** The value the check read; null when it is empty or only repeats the status (« Ok », « Failed »). */
    private function summary(StoredCheckResult $result): ?string
    {
        $summary = $this->filled($result->shortSummary);

        if ($summary === null || strtolower($summary) === strtolower($result->status)) {
            return null;
        }

        return $summary;
    }

    private function hint(string $name): ?string
    {
        $key = "devops::console.health.hints.{$name}";

        return Lang::has($key) ? (string) __($key) : null;
    }

    private function rank(string $status): int
    {
        $rank = array_search($status, self::STATUS_ORDER, true);

        return $rank === false ? count(self::STATUS_ORDER) : $rank;
    }

    /**
     * @param  mixed  $value
     */
    private function filled($value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
