<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDueDateResolver;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PropertyTaxDueDateResolverTest extends TestCase
{
    private function assessment(int $fiscalYear): Assessment
    {
        return (new Assessment)->forceFill(['fiscal_year' => $fiscalYear]);
    }

    public function test_prior_year_debt_stays_payable_until_the_end_of_today(): void
    {
        $now = Carbon::parse('2026-10-07 10:15:00');

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2025)], new Statute, $now);

        $this->assertSame('2026-10-08 04:59:59', $due->format('Y-m-d H:i:s'));
    }

    public function test_current_year_without_discount_is_due_at_the_end_of_the_day_before_interest_starts(): void
    {
        $now = Carbon::parse('2026-02-10 09:00:00');
        $statute = (new Statute)->forceFill(['interest_start_month' => 4]);

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2026)], $statute, $now);

        $this->assertSame('2026-04-01 04:59:59', $due->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $due->getTimezone()->getName());
    }

    public function test_current_year_with_interest_already_started_is_payable_through_today(): void
    {
        $now = Carbon::parse('2026-10-15 14:00:00', 'America/Bogota')->utc();
        $statute = (new Statute)->forceFill(['interest_start_month' => 7]);

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2026)], $statute, $now);

        $this->assertSame('2026-10-16 04:59:59', $due->format('Y-m-d H:i:s'));
    }

    public function test_due_date_is_the_end_of_the_bogota_day_even_when_utc_is_already_tomorrow(): void
    {
        $now = Carbon::parse('2026-10-15 20:00:00', 'America/Bogota')->utc();
        $statute = (new Statute)->forceFill(['interest_start_month' => 7]);

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2026)], $statute, $now);

        $this->assertSame('2026-10-16 04:59:59', $due->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-15 23:59:59', $due->copy()->setTimezone('America/Bogota')->format('Y-m-d H:i:s'));
    }
}
