<?php

namespace Tests\Public\Feature;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class LegalNotificationTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function makeNotifiedInvoice(int $consecutive = 1): PersuasiveInvoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => [
                'name' => 'Juan Carlos Perez',
                'identification_number' => '12345678',
                'is_main' => true,
                'fiscal_year' => 2026,
            ])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);

        return PersuasiveInvoice::create([
            'property_id' => $property->id,
            'persuasive_invoice_generation_id' => $generation->id,
            'consecutive' => $consecutive,
            'amount' => 50000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    public function test_index_lists_only_mass_generated_invoices(): void
    {
        $notified = $this->makeNotifiedInvoice();

        Invoice::create([
            'property_id' => Property::first()->id,
            'consecutive' => 99,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->get(route('public.legal-notifications.index', absolute: false));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('legal-notifications/Index')
            ->has('notifications.data', 1)
            ->where('notifications.data.0.consecutive', $notified->consecutive)
        );
    }

    public function test_index_shows_only_the_latest_invoice_per_consecutive(): void
    {
        $older = $this->makeNotifiedInvoice(1);
        $older->created_at = now()->subDay();
        $older->save();

        $newer = $this->makeNotifiedInvoice(1);
        $newer->created_at = now();
        $newer->save();

        $response = $this->get(route('public.legal-notifications.index', absolute: false));

        $response->assertInertia(fn ($page) => $page
            ->has('notifications.data', 1)
            ->where('notifications.data.0.id', $newer->id)
        );
    }

    public function test_index_search_finds_notification_by_owner_name(): void
    {
        $this->makeNotifiedInvoice();

        $found = $this->get(route('public.legal-notifications.index', ['search' => 'Juan Carlos'], false));
        $found->assertInertia(fn ($page) => $page->has('notifications.data', 1));

        $missing = $this->get(route('public.legal-notifications.index', ['search' => 'Nadie'], false));
        $missing->assertInertia(fn ($page) => $page->has('notifications.data', 0));
    }

    public function test_download_returns_pdf_for_mass_generated_invoice(): void
    {
        $invoice = $this->makeNotifiedInvoice();

        $response = $this->get(route('public.legal-notifications.download', $invoice, false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_download_rejects_regular_invoices(): void
    {
        $property = PropertyFactory::new()->create();

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 7,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $this->get(route('public.legal-notifications.download', $invoice, false))->assertNotFound();
    }

    public function test_batch_download_returns_pdf_for_consecutive_range(): void
    {
        $this->makeNotifiedInvoice(1);
        $this->makeNotifiedInvoice(2);

        $response = $this->get(route('public.legal-notifications.batch.download', ['from' => 1, 'to' => 2], false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }
}
