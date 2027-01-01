<?php

namespace Tests\Office\Unit\Support;

use App\Office\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalDateTest extends TestCase
{
    /**
     * 23:30 in Bogotá, when UTC is already on the next day.
     */
    #[DataProvider('lateEvenings')]
    public function test_late_in_the_evening_it_is_still_today(string $utc, string $day, string $starts, string $ends): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));

        $this->assertSame($day, LocalDate::today());
        $this->assertSame($day, LocalDate::of(now()));
        $this->assertSame($starts, LocalDate::startOfDay()->toDateTimeString());
        $this->assertSame($ends, LocalDate::endOfDay()->toDateTimeString());
        $this->assertSame('UTC', LocalDate::startOfDay()->timezoneName);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function lateEvenings(): array
    {
        return [
            'an ordinary day' => ['2026-10-02 04:30:00', '2026-10-01', '2026-10-01 05:00:00', '2026-10-02 04:59:59'],
            'the last of the year' => ['2027-01-01 04:30:00', '2026-12-31', '2026-12-31 05:00:00', '2027-01-01 04:59:59'],
        ];
    }

    public function test_the_edges_of_a_day_belong_to_it(): void
    {
        $this->assertSame('2026-10-01', LocalDate::of(CarbonImmutable::parse('2026-10-01 05:00:00', 'UTC')));
        $this->assertSame('2026-09-30', LocalDate::of(CarbonImmutable::parse('2026-10-01 04:59:59', 'UTC')));
        $this->assertSame('2026-10-01', LocalDate::of(LocalDate::endOfDay('2026-10-01')));
    }

    public function test_an_instant_of_another_timezone_is_converted_and_not_changed(): void
    {
        $instant = Carbon::parse('2026-10-02 01:00:00', 'Europe/Madrid');

        $this->assertSame('2026-10-01', LocalDate::of($instant));
        $this->assertSame('Europe/Madrid', $instant->timezoneName);
    }

    public function test_what_was_typed_is_read_on_the_entitys_clock(): void
    {
        $this->assertSame('2027-01-01 05:00:00', LocalDate::parse('2027-01-01')->toDateTimeString());
        $this->assertSame('2026-10-01 15:00:00', LocalDate::parse('2026-10-01 10:00:00')->toDateTimeString());
        $this->assertSame('2026-10-01 10:00:00', LocalDate::parse('2026-10-01T10:00:00Z')->toDateTimeString());
    }

    public function test_a_range_covers_both_days(): void
    {
        [$from, $to] = LocalDate::range('2026-10-01', '2026-10-03');

        $this->assertSame(['2026-10-01 05:00:00', '2026-10-04 04:59:59'], [$from->toDateTimeString(), $to->toDateTimeString()]);
    }
}
