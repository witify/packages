<?php

namespace Witify\Devops\Tests;

use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Witify\Devops\Actions\RemoveHostChecksOnLaravelCloudAction;
use Witify\Devops\Checks\CpuCheck;
use Witify\Devops\Checks\FailedJobsCheck;
use Witify\Devops\Tests\Concerns\InteractsWithEnvironmentVariables;
use Witify\Devops\Tests\Fixtures\StubCheck;

class LaravelCloudChecksTest extends TestCase
{
    use InteractsWithEnvironmentVariables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setEnvironmentVariable('LARAVEL_CLOUD', null);
        $this->setEnvironmentVariable('LARAVEL_CLOUD_ENV_UUID', null);

        Health::clearChecks()->checks([
            CpuCheck::new(),
            FailedJobsCheck::new(),
            UsedDiskSpaceCheck::new(),
            StubCheck::new()->name('Database'),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreEnvironmentVariables();

        parent::tearDown();
    }

    public function test_on_laravel_cloud_the_cpu_and_disk_checks_are_removed(): void
    {
        $this->setEnvironmentVariable('LARAVEL_CLOUD', '1');

        app(RemoveHostChecksOnLaravelCloudAction::class)->handle();

        $this->assertSame(['FailedJobs', 'Database'], $this->registeredCheckNames());
    }

    public function test_an_environment_id_alone_marks_laravel_cloud(): void
    {
        $this->setEnvironmentVariable('LARAVEL_CLOUD_ENV_UUID', 'env-9f3c2b1a');

        app(RemoveHostChecksOnLaravelCloudAction::class)->handle();

        $this->assertSame(['FailedJobs', 'Database'], $this->registeredCheckNames());
    }

    public function test_on_a_server_every_check_stays(): void
    {
        app(RemoveHostChecksOnLaravelCloudAction::class)->handle();

        $this->assertSame(['Cpu', 'FailedJobs', 'UsedDiskSpace', 'Database'], $this->registeredCheckNames());
    }

    /**
     * @return list<string>
     */
    private function registeredCheckNames(): array
    {
        return Health::registeredChecks()->map(fn (Check $check): string => $check->getName())->values()->all();
    }
}
