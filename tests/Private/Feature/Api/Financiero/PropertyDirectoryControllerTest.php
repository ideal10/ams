<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PropertyDirectoryControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:read']);
    }

    public function test_index_filters_by_owner_code_and_address(): void
    {
        $this->makeBilledInvoice(consecutive: 7, cadastralCode: '01-02-03');
        PropertyFactory::new()->hasOwners(1, fn () => ['fiscal_year' => 2024, 'name' => 'Otro Dueño', 'identification_number' => '1', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => '09-09-09']);

        $this->getJson(route('private.api.financiero.property-tax.property-directory.index', ['owner_name' => 'ana']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cadastral_code', '01-02-03')
            ->assertJsonPath('data.0.address', 'Calle 2024')
            ->assertJsonPath('data.0.appraisal', '100000')
            ->assertJsonPath('data.0.main_owner.name', 'Ana Pérez');

        $this->getJson(route('private.api.financiero.property-tax.property-directory.index', ['address' => 'Calle 2023']))
            ->assertJsonCount(1, 'data');
        $this->getJson(route('private.api.financiero.property-tax.property-directory.index'))
            ->assertJsonCount(2, 'data');
    }

    public function test_index_finds_an_owner_whose_document_number_is_zero(): void
    {
        PropertyFactory::new()->hasOwners(1, fn () => ['fiscal_year' => 2024, 'name' => 'Cero', 'identification_number' => '0', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => '05-05-05']);
        PropertyFactory::new()->hasOwners(1, fn () => ['fiscal_year' => 2024, 'name' => 'Otro', 'identification_number' => '7', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => '06-06-06']);

        $this->getJson(route('private.api.financiero.property-tax.property-directory.index', ['owner_identification' => '0']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cadastral_code', '05-05-05')
            ->assertJsonPath('data.0.main_owner.identification_number', '0');
    }

    public function test_lookup_gives_each_propertys_years_and_their_state(): void
    {
        $invoice = $this->makeBilledInvoice(consecutive: 7, cadastralCode: '01-02-03');
        $invoice->property->records()->where('fiscal_year', 2023)->update(['paid_at' => now()]);

        $this->postJson(route('private.api.financiero.property-tax.property-directory.lookup'), [
            'cadastral_codes' => ['01-02-03', 'nope'],
            'fiscal_years' => [2023, 2024],
        ])
            ->assertOk()
            ->assertJsonPath('data.0.years.0.fiscal_year', 2023)
            ->assertJsonPath('data.0.years.0.state', 'paid')
            ->assertJsonPath('data.0.years.1.state', 'outstanding')
            ->assertJsonPath('missing', ['nope']);
    }

    public function test_history_gives_records_owners_and_settlements(): void
    {
        $invoice = $this->makeBilledInvoice(consecutive: 7, cadastralCode: '01-02-03');
        $forgiveness = Forgiveness::forceCreate(['property_id' => $invoice->property_id, 'consecutive' => 4, 'years' => [2023], 'resolution_number' => 'R-1']);
        $forgiveness->assessments()->attach($invoice->assessments->firstWhere('fiscal_year', 2023)->id);

        $this->getJson(route('private.api.financiero.property-tax.property-directory.history', ['cadastral_code' => '01-02-03']))
            ->assertOk()
            ->assertJsonCount(2, 'records')
            ->assertJsonPath('owners.0.fiscal_year', 2024)
            ->assertJsonPath('owners.0.owners.0.name', 'Ana Pérez')
            ->assertJsonPath('settlements.0.kind', 'forgiveness')
            ->assertJsonPath('settlements.0.resolution_number', 'R-1')
            ->assertJsonPath('settlements.0.years.0.property', '800');
    }
}
