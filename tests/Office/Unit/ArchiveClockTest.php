<?php

namespace Tests\Office\Unit;

use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Tests\TestCase;

class ArchiveClockTest extends TestCase
{
    public function test_the_day_and_the_year_are_those_of_the_entity(): void
    {
        // 23:30 on 31 December in Bogotá.
        $this->travelTo('2027-01-01 04:30:00');

        $this->assertSame(['2026-12-31', 2026, '2026-12-31 23:30', ''], [ArchiveClock::today(), ArchiveClock::now()->year, ArchiveClock::moment(now()), ArchiveClock::moment(null)]);
    }
}
