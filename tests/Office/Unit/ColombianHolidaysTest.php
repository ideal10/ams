<?php

namespace Tests\Office\Unit;

use App\Office\Services\Mipg\DocumentManagement\ColombianHolidays;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ColombianHolidaysTest extends TestCase
{
    public function test_the_holidays_of_2024(): void
    {
        $this->assertSame([
            '2024-01-01', '2024-01-08', '2024-03-25', '2024-03-28', '2024-03-29', '2024-05-01', '2024-05-13', '2024-06-03', '2024-06-10',
            '2024-07-01', '2024-07-20', '2024-08-07', '2024-08-19', '2024-10-14', '2024-11-04', '2024-11-11', '2024-12-08', '2024-12-25',
        ], ColombianHolidays::of(2024));
    }

    public function test_a_moved_holiday_already_on_monday_stays(): void
    {
        $this->assertContains('2025-01-06', ColombianHolidays::of(2025));
        $this->assertContains('2025-04-17', ColombianHolidays::of(2025), 'Holy Thursday.');
        $this->assertContains('2025-06-30', ColombianHolidays::of(2025), 'Saint Peter and the Sacred Heart fall on the same Monday.');
    }

    public function test_business_days_skip_weekends_and_holidays(): void
    {
        $this->assertFalse(ColombianHolidays::isBusinessDay(CarbonImmutable::parse('2024-03-28')));
        $this->assertFalse(ColombianHolidays::isBusinessDay(CarbonImmutable::parse('2024-03-30')));
        $this->assertTrue(ColombianHolidays::isBusinessDay(CarbonImmutable::parse('2024-04-01')));
        $this->assertSame('2024-04-01', ColombianHolidays::addBusinessDays('2024-03-27', 1));
        $this->assertSame('2025-01-02', ColombianHolidays::addBusinessDays('2024-12-31', 1));
        $this->assertSame('2024-03-27', ColombianHolidays::addBusinessDays('2024-03-27', 0));
    }
}
