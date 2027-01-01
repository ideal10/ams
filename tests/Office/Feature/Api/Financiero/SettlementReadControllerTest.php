<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Support\LocalDate;
use Illuminate\Support\Carbon;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class SettlementReadControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:read']);
    }

    public function test_forgiveness_created_in_the_range_comes_with_its_settled_amounts(): void
    {
        $invoice = $this->makeBilledInvoice();
        Carbon::setTestNow('2026-05-10 09:00');
        $forgiveness = Forgiveness::forceCreate(['property_id' => $invoice->property_id, 'consecutive' => 4, 'years' => [2023], 'amount' => 800]);
        $forgiveness->assessments()->attach($invoice->assessments->firstWhere('fiscal_year', 2023)->id);
        Carbon::setTestNow('2026-07-01 09:00');
        Forgiveness::forceCreate(['property_id' => $invoice->property_id, 'consecutive' => 5, 'years' => [2024]]);
        Carbon::setTestNow();

        $this->getJson(route('office.api.financiero.property-tax.settlements.index', ['kind' => 'forgiveness', 'from' => '2026-05-01', 'to' => '2026-05-31']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.consecutive', 4)
            ->assertJsonPath('data.0.amount', '800')
            ->assertJsonPath('data.0.cadastral_code', '01-02-03')
            ->assertJsonPath('data.0.years.0.fiscal_year', 2023)
            ->assertJsonPath('data.0.years.0.property', '800');
    }

    public function test_exemptions_are_listed_by_kind(): void
    {
        $invoice = $this->makeBilledInvoice();
        Exemption::forceCreate(['property_id' => $invoice->property_id, 'kind' => 'exoneration', 'consecutive' => 1]);
        Exemption::forceCreate(['property_id' => $invoice->property_id, 'kind' => 'exemption', 'consecutive' => 1]);

        $this->getJson(route('office.api.financiero.property-tax.settlements.index', ['kind' => 'exoneration', 'from' => LocalDate::today(), 'to' => LocalDate::today()]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'exoneration');
    }
}
