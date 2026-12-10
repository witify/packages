<?php

namespace Witify\Devops\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Checks\Check;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Facades\Health;
use Witify\Devops\Actions\GetHealthChecksAction;
use Witify\Devops\Tests\Fixtures\StubCheck;
use Witify\Devops\Tests\Fixtures\TechnicalCheck;

class HealthChecksTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_lists_nothing_before_the_first_run(): void
    {
        $this->assertSame([], app(GetHealthChecksAction::class)->handle());
    }

    public function test_it_lists_the_checks_the_worst_first_in_the_order_they_ran(): void
    {
        $this->runChecks([
            StubCheck::new()->name('Cache'),
            TechnicalCheck::new(),
            StubCheck::new()->name('Database')->outcome('failed', 'Connection refused'),
            StubCheck::new()->name('UsedDiskSpace')->outcome('ok', '', '42%'),
        ]);

        $checks = app(GetHealthChecksAction::class)->handle();

        $this->assertSame(['Database', 'Technical', 'Cache', 'UsedDiskSpace'], array_map(fn ($check): string => $check->name, $checks));
        $this->assertSame(['failed', 'warning', 'ok', 'ok'], array_map(fn ($check): string => $check->status, $checks));
    }

    public function test_a_check_that_does_not_pass_carries_its_message_and_a_hint(): void
    {
        $this->runChecks([
            StubCheck::new()->name('Database')->outcome('failed', 'Connection refused'),
            TechnicalCheck::new(),
            StubCheck::new()->name('UsedDiskSpace')->outcome('ok', 'Not a problem', '42%'),
        ]);

        [$database, $technical, $disk] = app(GetHealthChecksAction::class)->handle();

        $this->assertSame('Database', $database->label);
        $this->assertSame('Connection refused', $database->message);
        $this->assertStringContainsString('DB_*', (string) $database->hint);
        $this->assertNull($database->summary);
        $this->assertFalse($database->passes());

        // A check the package does not know keeps the label laravel-health stored, and has no hint.
        $this->assertSame('Technical', $technical->label);
        $this->assertSame('Technical warning', $technical->message);
        $this->assertNull($technical->hint);

        // A check that passes shows the value it read, and neither a message nor a hint.
        $this->assertSame('Disk space', $disk->label);
        $this->assertSame('42%', $disk->summary);
        $this->assertNull($disk->message);
        $this->assertNull($disk->hint);
        $this->assertTrue($disk->passes());
    }

    public function test_the_console_shows_each_check_with_its_message_and_what_to_do(): void
    {
        $this->runChecks([
            StubCheck::new()->name('Database')->outcome('failed', 'Connection refused'),
            StubCheck::new()->name('UsedDiskSpace')->outcome('ok', '', '42%'),
        ]);

        $this->get('/devops')
            ->assertOk()
            ->assertSee('data-health="attention"', false)
            ->assertSee('A check needs attention')
            ->assertSee('data-check="Database"', false)
            ->assertSee('Connection refused')
            ->assertSee('check the DB_* variables')
            ->assertSee('data-check="UsedDiskSpace"', false)
            ->assertSee('Disk space')
            ->assertSee('42%')
            ->assertDontSee('data-health="all-ok"', false)
            ->assertDontSee('data-health="stale"', false);
    }

    public function test_the_console_says_when_every_check_passes(): void
    {
        $this->runChecks([StubCheck::new()->name('Database'), StubCheck::new()->name('Cache')]);

        $this->get('/devops')
            ->assertOk()
            ->assertSee('data-health="all-ok"', false)
            ->assertSee('Every check passes.')
            ->assertDontSee('data-health="attention"', false);
    }

    public function test_the_console_warns_when_the_checks_stopped_running(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-06 14:00:00', 'UTC'));

        $this->runChecks([StubCheck::new()->name('Database')]);

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:04:00', 'UTC'));

        $this->get('/devops')->assertOk()->assertDontSee('data-health="stale"', false);

        Carbon::setTestNow(Carbon::parse('2026-08-06 14:06:00', 'UTC'));

        $this->get('/devops')
            ->assertOk()
            ->assertSee('data-health="stale"', false)
            ->assertSee('The checks have not run since 2026-08-06 14:00:00');
    }

    public function test_the_console_translates_the_checks(): void
    {
        app()->setLocale('fr');

        $this->runChecks([StubCheck::new()->name('Database')->outcome('failed', 'Connection refused')]);

        $this->get('/devops')
            ->assertOk()
            ->assertSee('Base de données')
            ->assertSee('vérifiez les variables DB_*');
    }

    /**
     * @param  list<Check>  $checks
     */
    private function runChecks(array $checks): void
    {
        Health::clearChecks();
        Health::checks($checks);

        Artisan::call(RunHealthChecksCommand::class, ['--no-notification' => true]);
    }
}
