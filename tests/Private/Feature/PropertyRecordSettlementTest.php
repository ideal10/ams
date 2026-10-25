<?php

namespace Tests\Private\Feature;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Services\Treasury\PropertyRecordSettlementService;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use Illuminate\Support\Carbon;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class PropertyRecordSettlementTest extends TenantTestCase
{
    use MakesBillableProperty;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));
    }

    private function settler(Property $property): Forgiveness
    {
        return Forgiveness::create([
            'property_id' => $property->id,
            'years' => [2018],
            'reason' => 'Prescripción',
            'resolution_number' => 'RES-1',
            'amount' => 100,
            'consecutive' => Forgiveness::nextConsecutive(),
        ]);
    }

    /**
     * @return array<int>
     */
    private function calculatedYears(Property $property): array
    {
        return collect(app(PropertyTaxCalculationService::class)->calculate($property))
            ->map(fn (Assessment $assessment): int => (int) $assessment->fiscal_year)
            ->sort()->values()->all();
    }

    public function test_settled_years_are_excluded_from_the_debt_calculation(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2019, 2026]);
        $service = app(PropertyRecordSettlementService::class);

        $service->settle($this->settler($property), $property, [2018, 2019]);

        $this->assertSame([2026], $this->calculatedYears($property));
        $this->assertSame(2, PropertyRecord::whereNotNull('settled_at')->count());
    }

    public function test_settling_marks_every_version_of_the_year_and_records_the_settler(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2026]);
        $property->records()->inYear(2018)->first()->replicate()->save();
        $settler = $this->settler($property);

        app(PropertyRecordSettlementService::class)->settle($settler, $property, [2018]);

        $versions = $property->records()->inYear(2018)->get();
        $this->assertCount(2, $versions);
        $versions->each(fn (PropertyRecord $record) => $this->assertTrue($record->settled_by->is($settler)));
    }

    public function test_unsettle_reopens_only_the_years_settled_by_that_document(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2019, 2026]);
        $service = app(PropertyRecordSettlementService::class);
        $first = $this->settler($property);
        $second = $this->settler($property);
        $service->settle($first, $property, [2018]);
        $service->settle($second, $property, [2019]);
        $property->records()->inYear(2026)->first()->update(['paid_at' => now()]);

        $service->unsettle($first);

        $this->assertSame([2018], $this->calculatedYears($property));
        $this->assertSame([2019], $service->settledYears($second));
        $this->assertNotNull($property->records()->inYear(2026)->first()->paid_at);
    }

    public function test_a_paid_year_is_not_settleable(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2026]);
        $property->records()->inYear(2018)->first()->update(['paid_at' => now()]);

        $this->expectException(PropertyTaxCalculationException::class);

        app(PropertyRecordSettlementService::class)->assertYearsSettleable($property, [2018]);
    }

    public function test_an_already_settled_year_is_not_settleable_again(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2026]);
        $service = app(PropertyRecordSettlementService::class);
        $service->settle($this->settler($property), $property, [2018]);

        $this->expectException(PropertyTaxCalculationException::class);

        $service->assertYearsSettleable($property, [2018]);
    }

    public function test_a_year_on_a_pending_invoice_is_not_settleable(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2026]);
        $property->invoices()->create([
            'years' => [2018],
            'amount' => 100,
            'due_date' => now()->addDays(10),
            'consecutive' => 1,
        ]);

        $this->expectException(PropertyTaxCalculationException::class);

        app(PropertyRecordSettlementService::class)->assertYearsSettleable($property, [2018]);
    }

    public function test_outstanding_years_are_settleable(): void
    {
        $property = $this->makeBillablePropertyForYears([2018, 2026]);

        app(PropertyRecordSettlementService::class)->assertYearsSettleable($property, [2018, 2026]);

        $this->assertSame([2018, 2026], $this->calculatedYears($property));
    }
}
