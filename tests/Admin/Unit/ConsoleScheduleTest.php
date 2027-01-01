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

    public function test_expired_invoices_are_annulled_daily_after_midnight_on_the_entitys_clock(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'treasury:annul-expired-invoices'));

        $this->assertNotNull($event);
        $this->assertSame(['30 0 * * *', 'America/Bogota'], [$event->expression, $event->timezone]);
    }

    public function test_financiero_users_are_refreshed_every_hour_without_opening_entities(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'identity:import-financiero-users'));

        $this->assertNotNull($event);
        $this->assertStringEndsWith('--refresh', $event->command);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertFalse($event->filtersPass(app()), 'only while the issuer is on');
    }

    public function test_both_applications_are_compared_at_night_on_the_entitys_clock(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'financiero:compare --queue'));

        $this->assertNotNull($event);
        $this->assertSame(['30 2 * * *', 'America/Bogota'], [$event->expression, $event->timezone]);
    }
}
