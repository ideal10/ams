<?php

namespace Tests\Private\Unit;

use App\Private\Support\Treasury\LegacyTimestamps;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegacyTimestampsTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function eras(): array
    {
        return [
            'Bogota wall-clock before the server migration' => ['2024-06-01 12:00:00', '2024-06-01 17:00:00'],
            'last second before the migration' => ['2025-03-04 23:59:59', '2025-03-05 04:59:59'],
            'first second of the UTC era' => ['2025-03-05 00:00:00', '2025-03-05 00:00:00'],
            'inside the UTC era' => ['2025-11-20 08:30:00', '2025-11-20 08:30:00'],
            'last second of the UTC era' => ['2026-05-08 23:59:59', '2026-05-08 23:59:59'],
            'first second of the Docker era' => ['2026-05-09 00:00:00', '2026-05-09 05:00:00'],
            'inside the Docker era' => ['2026-08-01 12:00:00', '2026-08-01 17:00:00'],
            'a historical date uses the zone rules of its time (UTC-4 then)' => ['1993-01-01 04:00:00', '1993-01-01 08:00:00'],
        ];
    }

    #[DataProvider('eras')]
    public function test_event_timestamps_are_converted_by_the_era_they_fall_in(string $stored, string $expectedUtc): void
    {
        $this->assertSame($expectedUtc, LegacyTimestamps::event($stored));
    }

    public function test_an_absent_timestamp_is_now_or_null_as_asked(): void
    {
        $this->assertNull(LegacyTimestamps::event(null, false));
        $this->assertNull(LegacyTimestamps::event('', false));
        $this->assertNotNull(LegacyTimestamps::event(null));
    }

    public function test_a_proven_offset_replaces_the_era_rule(): void
    {
        $this->assertSame('2025-06-01 17:00:00', LegacyTimestamps::event('2025-06-01 12:00:00', offsetHours: 5));
        $this->assertSame('2025-06-01 07:00:00', LegacyTimestamps::event('2025-06-01 12:00:00', offsetHours: -5));
    }

    public function test_business_dates_stay_on_their_day_in_any_era(): void
    {
        $this->assertSame('2025-01-01 00:00:00', LegacyTimestamps::businessDate('2025-01-01 00:00:00'));
        $this->assertSame('2025-01-01 00:00:00', LegacyTimestamps::businessDate('2025-01-01 05:00:00'));
        $this->assertSame('1993-01-01 00:00:00', LegacyTimestamps::businessDate('1993-01-01 04:00:00'));
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function deadlines(): array
    {
        return [
            'end of the previous Bogota day' => ['2026-03-31T04:59:59.999999Z', '2026-03-30 23:59:59'],
            'Bogota midnight' => ['2026-03-31T05:00:00.000000Z', '2026-03-31 23:59:59'],
            'an afternoon instant' => ['2026-03-31T14:05:32.000000Z', '2026-03-31 23:59:59'],
            'an impossible date' => ['2026-04-31T04:59:59.999999Z', null],
            'not an ISO date' => ['soon', null],
            'absent' => [null, null],
        ];
    }

    #[DataProvider('deadlines')]
    public function test_a_deadline_is_the_end_of_the_bogota_day(?string $iso, ?string $expected): void
    {
        $this->assertSame($expected, LegacyTimestamps::deadlineDay($iso));
    }

    public function test_certificate_validity_ends_at_the_last_second_of_the_year_in_bogota_time(): void
    {
        $this->assertSame('2024-12-31 23:59:59', LegacyTimestamps::validUntil('2024-12-31T23:59:59.999999-05:00'));
        $this->assertSame('2024-12-31 23:59:59', LegacyTimestamps::validUntil('2025-01-01T04:59:59.999999Z'));
        $this->assertSame('2024-06-30 10:00:00', LegacyTimestamps::validUntil('2024-06-30T15:00:00Z'), 'a validity that is not a year end keeps its local time');
        $this->assertNull(LegacyTimestamps::validUntil(null));
    }

    public function test_an_invoice_proves_an_offset_that_differs_from_its_eras_standard(): void
    {
        // UTC era (standard 0) but the write was Bogota wall-clock: the deadline instant is 5h later.
        $this->assertSame(5, LegacyTimestamps::invoiceOffsetHours('2025-06-01 12:00:00', '2025-06-01T17:00:03.000000Z'));
        // Consistent with its era: nothing to correct.
        $this->assertNull(LegacyTimestamps::invoiceOffsetHours('2025-06-01 12:00:00', '2025-06-01T12:00:03.000000Z'));
        // Bogota era (standard 5) but written in UTC.
        $this->assertSame(0, LegacyTimestamps::invoiceOffsetHours('2024-06-01 12:00:00', '2024-06-01T12:00:03.000000Z'));
        // An end-of-day deadline proves nothing.
        $this->assertNull(LegacyTimestamps::invoiceOffsetHours('2025-06-01 12:00:00', '2025-06-30T04:59:59.999999Z'));
        $this->assertNull(LegacyTimestamps::invoiceOffsetHours('2025-06-01 12:00:00', null));
    }
}
