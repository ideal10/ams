<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class NotificationControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = PrivateUserFactory::new()->create();
    }

    private function makeMassInvoice(string $ownerName, int $consecutive): PersuasiveInvoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => $ownerName])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->create();

        $generation = PersuasiveInvoiceGeneration::firstOrCreate([]);

        return PersuasiveInvoice::create([
            'property_id' => $property->id,
            'persuasive_invoice_generation_id' => $generation->id,
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    public function test_index_lists_only_mass_generated_invoices(): void
    {
        $this->makeMassInvoice('JUAN PEREZ', 1);

        // A manually generated invoice must NOT appear.
        $property = PropertyFactory::new()->create();
        Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 99,
            'amount' => 500,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.notifications.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/notifications/Index')
            ->has('invoices.data', 1)
        );
    }

    public function test_index_includes_manually_created_invoices_with_no_generation(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'MANUAL OWNER'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->create();

        $manual = PersuasiveInvoice::create([
            'property_id' => $property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.notifications.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $manual->id)
            ->where('invoices.data.0.persuasive_invoice_generation_id', null)
        );
    }

    public function test_search_filters_by_owner_name(): void
    {
        $this->makeMassInvoice('JUAN PEREZ', 1);
        $this->makeMassInvoice('ANA GOMEZ', 2);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.notifications.index', ['search' => 'GOMEZ']));

        $response->assertInertia(fn ($page) => $page->has('invoices.data', 1));
    }
}
