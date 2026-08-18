<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PropertyControllerTest extends TenantTestCase
{
    use RefreshDatabase;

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
