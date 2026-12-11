<?php

namespace Witify\Devops\Actions;

use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Health;

/**
 * On Laravel Cloud, the CPU load and the disk a container sees are those of the shared
 * host and of the image rebuilt on every deploy: they warn about nothing the application
 * can act on. The checks are removed there, so every project can keep one list of checks.
 */
class RemoveHostChecksOnLaravelCloudAction
{
    public function __construct(private Health $health, private GetHostingAction $getHosting) {}

    public function handle(): void
    {
        if (! $this->getHosting->handle()->isLaravelCloud()) {
            return;
        }

        $checks = $this->health->registeredChecks();
        $kept = $checks->reject(fn (Check $check): bool => $this->measuresTheHost($check));

        if ($kept->count() === $checks->count()) {
            return;
        }

        $this->health->clearChecks()->checks($kept->values()->all());
    }

    private function measuresTheHost(Check $check): bool
    {
        return $check instanceof CpuLoadCheck || $check instanceof UsedDiskSpaceCheck;
    }
}
