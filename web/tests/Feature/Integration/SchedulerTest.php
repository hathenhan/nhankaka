<?php

namespace Tests\Feature\Integration;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    /**
     * Artisan commands the scheduler must run, with the number of entries of each.
     */
    private const EXPECTED = [
        'payments:expire-pending' => 1,
        'orders:cancel-stale' => 1,
        'crm:retry-failed' => 1,
        'rentals:sync-status' => 1,
        'rentals:remind-expiring' => 1,
        'queue:prune-failed' => 1,
        'cache:prune-expired' => 1,
        'auth:clear-resets' => 2, // admin broker + customer broker
    ];

    public function test_every_scheduled_command_is_listed_exactly_once(): void
    {
        $lines = collect($this->app->make(Schedule::class)->events())
            ->map(fn (Event $event): string => trim((string) preg_replace('/^.*?\bartisan[\'"]?\s+/', '', (string) $event->command)))
            ->all();

        $this->assertSame($lines, array_values(array_unique($lines)), 'a command line is scheduled twice');

        $names = array_count_values(array_map(static fn (string $line): string => explode(' ', $line)[0], $lines));
        ksort($names);
        $expected = self::EXPECTED;
        ksort($expected);

        $this->assertSame($expected, $names);
    }

    public function test_scheduled_commands_exist_and_do_not_overlap(): void
    {
        $registered = array_keys(Artisan::all());

        foreach (array_keys(self::EXPECTED) as $name) {
            $this->assertContains($name, $registered, "{$name} is not a registered command");
        }

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            $this->assertTrue($event->withoutOverlapping, "{$event->command} may overlap");
        }
    }
}
