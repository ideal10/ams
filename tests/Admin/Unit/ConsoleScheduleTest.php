<?php

namespace Tests\Admin\Unit;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ConsoleScheduleTest extends TestCase
{
    public function test_every_scheduled_event_runs_on_one_server(): void
    {
        $events = app(Schedule::class)->events();

        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            $this->assertTrue($event->onOneServer, "{$event->command} must call onOneServer()");
        }
    }

    public function test_expired_invoices_are_annulled_daily_after_midnight(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'treasury:annul-expired-invoices'));

        $this->assertNotNull($event);
        $this->assertSame('30 0 * * *', $event->expression);
    }
}
