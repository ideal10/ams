<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Tests\TenantTestCase;

class PropertyControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();
    }

    public function test_show_includes_invoice_history(): void
    {
        $invoice = Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/Show')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $invoice->id));
    }

    public function test_show_orders_owners_and_records_by_fiscal_year_not_creation_time(): void
    {
        $newerYearOlderRow = PropertyOwnerFactory::new()->for($this->property)->create(['fiscal_year' => 2025, 'order' => 1, 'is_main' => true]);
        $newerYearOlderRow->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $olderYearNewerRow = PropertyOwnerFactory::new()->for($this->property)->create(['fiscal_year' => 2020, 'order' => 1, 'is_main' => true]);
        $olderYearNewerRow->forceFill(['created_at' => now()])->saveQuietly();
        $this->property->records()->create(['fiscal_year' => 2025] + $this->recordAttributes())
            ->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $this->property->records()->create(['fiscal_year' => 2020] + $this->recordAttributes());

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property))
            ->assertInertia(fn ($page) => $page
                ->where('owners.data.0.id', $newerYearOlderRow->id)
                ->where('owners.data.1.id', $olderYearNewerRow->id)
                ->where('records.data.0.fiscal_year', 2025)
                ->where('records.data.1.fiscal_year', 2020));
    }

    /**
     * @return array<string, mixed>
     */
    private function recordAttributes(): array
    {
        return ['address' => 'Calle 1', 'appraisal_value' => 1000, 'stratum' => 1, 'hectares' => 0, 'square_meters' => 10, 'built_area' => 0, 'economic_destination_code' => 'A'];
    }

    public function test_download_streams_pdf(): void
    {
        Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.download', $this->property));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }
}
