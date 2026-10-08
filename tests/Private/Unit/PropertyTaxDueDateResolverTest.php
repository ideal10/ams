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

    public function test_prior_year_debt_is_payable_through_the_end_of_the_offset_day(): void
    {
        $now = Carbon::parse('2026-10-07 10:15:00');
        $statute = (new Statute)->forceFill(['due_date_offset' => 5]);

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2025)], $statute, $now);

        $this->assertSame('2026-10-12 23:59:59', $due->format('Y-m-d H:i:s'));
    }

    public function test_prior_year_debt_without_offset_stays_payable_until_the_end_of_today(): void
    {
        $now = Carbon::parse('2026-10-07 10:15:00');

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2025)], new Statute, $now);

        $this->assertSame('2026-10-07 23:59:59', $due->format('Y-m-d H:i:s'));
    }

    public function test_current_year_without_discount_is_due_at_the_end_of_the_day_before_interest_starts(): void
    {
        $now = Carbon::parse('2026-02-10 09:00:00');
        $statute = (new Statute)->forceFill(['interest_start_month' => 4, 'due_date_offset' => 0]);

        $due = (new PropertyTaxDueDateResolver)->resolve([$this->assessment(2026)], $statute, $now);

        $this->assertSame('2026-03-31 23:59:59', $due->format('Y-m-d H:i:s'));
    }
}
