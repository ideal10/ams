<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\InterestRateFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

/**
 * Debt is calculated by AMS's own rules: a statute charging 10‰ property
 * tax, no interest, so each unpaid 100,000 appraisal owes 1,000.
 */
class PropertyDebtControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();

        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2000, 'applies_to_year' => null,
            'applies_from_month' => 1, 'applies_to_month' => null,
            'interest_start_year' => null, 'interest_start_month' => null,
        ]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRateFactory::new()->create(['applies_in_year' => 2026, 'applies_in_month' => 6]);
    }

    public function test_show_lists_the_unpaid_years_with_their_amounts_and_what_already_covers_them(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $property = $this->propertyOwing('01-02-03', paidYears: [2024], unpaidYears: [2025, 2026]);
        Agreement::create(['property_id' => $property->id, 'consecutive' => 53, 'total_amount' => 1000, 'years' => [2025], 'agreed_at' => '2026-01-10']);
        Invoice::create(['property_id' => $property->id, 'consecutive' => 70, 'amount' => 1000, 'years' => [2026], 'due_date' => '2026-12-31']);

        $this->getJson(route('private.api.financiero.property-tax.property-debt.show', ['cadastral_code' => '01-02-03', 'as_of' => '2026-06-01']))
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('property.cadastral_code', '01-02-03')
            ->assertJsonPath('total', '2000')
            ->assertJsonPath('oldest_year', 2025)
            ->assertJsonPath('latest_year', 2026)
            ->assertJsonPath('years.0.fiscal_year', 2025)
            ->assertJsonPath('years.0.property', '1000')
            ->assertJsonPath('years.0.agreement_consecutive', 53)
            ->assertJsonPath('years.1.pending_invoice_consecutive', 70)
            ->assertJsonPath('error', null);
    }

    public function test_index_walks_a_code_range_and_leaves_out_small_debts(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->propertyOwing('01-0001', unpaidYears: [2025, 2026]);
        $this->propertyOwing('01-0002', unpaidYears: [2026]);
        $this->propertyOwing('02-0001', unpaidYears: [2026]);

        $response = $this->getJson(route('private.api.financiero.property-tax.property-debts.index', [
            'code_from' => '01', 'code_to' => '01-9999', 'minimum_total' => 1500, 'as_of' => '2026-06-01',
        ]));

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.property.cadastral_code', '01-0001');
    }

    public function test_show_needs_the_read_ability(): void
    {
        $this->actAsFinanciero([]);

        $this->getJson(route('private.api.financiero.property-tax.property-debt.show', ['cadastral_code' => 'x']))->assertForbidden();
    }

    /**
     * @param  list<int>  $paidYears
     * @param  list<int>  $unpaidYears
     */
    private function propertyOwing(string $cadastralCode, array $paidYears = [], array $unpaidYears = []): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => '900123', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => $cadastralCode]);

        foreach ([...$paidYears, ...$unpaidYears] as $year) {
            $property->records()->create([
                'fiscal_year' => $year,
                'paid_at' => in_array($year, $paidYears, true) ? now() : null,
                'address' => 'Calle 1', 'appraisal_value' => 100000,
                'hectares' => 0.1, 'square_meters' => 100, 'built_area' => 80,
            ]);
        }

        return $property;
    }

    public function test_show_names_a_pending_authorized_invoice_that_covers_a_year(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $property = $this->propertyOwing('01-02-03', unpaidYears: [2025, 2026]);
        AuthorizedInvoice::create(['property_id' => $property->id, 'consecutive' => 71, 'amount' => 1000, 'years' => [2026], 'due_date' => '2026-12-31']);

        $this->getJson(route('private.api.financiero.property-tax.property-debt.show', ['cadastral_code' => '01-02-03', 'as_of' => '2026-06-01']))
            ->assertOk()
            ->assertJsonPath('years.0.pending_invoice_consecutive', null)
            ->assertJsonPath('years.1.pending_invoice_consecutive', 71);
    }
}
