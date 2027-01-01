<?php

namespace Tests\Counter\Feature;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Tests\TenantTestCase;

class LegalNotificationTest extends TenantTestCase
{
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

        $response = $this->get(route('counter.legal-notifications.index', absolute: false));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('legal-notifications/Index')
            ->has('notifications.data', 1)
            ->where('notifications.data.0.consecutive', $notified->consecutive)
        );
    }

    public function test_index_excludes_manually_created_persuasive_invoices(): void
    {
        $notified = $this->makeNotifiedInvoice();

        $property = PropertyFactory::new()->create();
        PersuasiveInvoice::create([
            'property_id' => $property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 99,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->get(route('counter.legal-notifications.index', absolute: false));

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

        $response = $this->get(route('counter.legal-notifications.index', absolute: false));

        $response->assertInertia(fn ($page) => $page
            ->has('notifications.data', 1)
            ->where('notifications.data.0.id', $newer->id)
        );
    }

    public function test_index_search_finds_notification_by_owner_name(): void
    {
        $this->makeNotifiedInvoice();

        $found = $this->get(route('counter.legal-notifications.index', ['search' => 'Juan Carlos'], false));
        $found->assertInertia(fn ($page) => $page->has('notifications.data', 1));

        $missing = $this->get(route('counter.legal-notifications.index', ['search' => 'Nadie'], false));
        $missing->assertInertia(fn ($page) => $page->has('notifications.data', 0));
    }

    public function test_download_returns_pdf_for_mass_generated_invoice(): void
    {
        $invoice = $this->makeNotifiedInvoice();

        $response = $this->get(route('counter.legal-notifications.download', $invoice, false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    /**
     * Regression test: makeNotifiedInvoice() creates a PersuasiveInvoice with
     * no Assessment rows, so test_download_returns_pdf_for_mass_generated_invoice
     * above never actually exercises the nested details.rate eager-load (Eloquent
     * skips eager-loading entirely when the parent relation returns zero rows).
     * AssessmentDetail::rate() was renamed to conceptRate() during the
     * Concept/ConceptRate refactor, but this controller's eager-load was never
     * updated, so downloading a persuasive invoice that actually has assessment
     * data threw a RelationNotFoundException.
     */
    public function test_download_returns_pdf_for_persuasive_invoice_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            consecutive: 1,
            batch: $generation,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->get(route('counter.legal-notifications.download', $invoice, false));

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

        $this->get(route('counter.legal-notifications.download', $invoice, false))->assertNotFound();
    }

    public function test_batch_download_returns_pdf_for_consecutive_range(): void
    {
        $this->makeNotifiedInvoice(1);
        $this->makeNotifiedInvoice(2);

        $response = $this->get(route('counter.legal-notifications.batch.download', ['from' => 1, 'to' => 2], false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_manual_mode_publishes_only_manually_created_invoices(): void
    {
        $this->useGenerationMode(PersuasiveInvoiceGenerationMode::MANUAL);
        $mass = $this->makeNotifiedInvoice(1);
        $manual = $this->makeManualInvoice(2);

        $this->get(route('counter.legal-notifications.index', absolute: false))
            ->assertInertia(fn ($page) => $page
                ->has('notifications.data', 1)
                ->where('notifications.data.0.id', $manual->id));

        $this->get(route('counter.legal-notifications.download', $manual, false))->assertOk();
        $this->get(route('counter.legal-notifications.download', $mass, false))->assertNotFound();
    }

    public function test_both_mode_publishes_manual_and_mass_invoices(): void
    {
        $this->useGenerationMode(PersuasiveInvoiceGenerationMode::BOTH);
        $this->makeNotifiedInvoice(1);
        $manual = $this->makeManualInvoice(2);

        $this->get(route('counter.legal-notifications.index', absolute: false))
            ->assertInertia(fn ($page) => $page->has('notifications.data', 2));

        $this->get(route('counter.legal-notifications.download', $manual, false))->assertOk();
        $this->get(route('counter.legal-notifications.batch.download', ['from' => 1, 'to' => 2], false))->assertOk();
    }

    public function test_mass_mode_does_not_serve_manually_created_invoices(): void
    {
        $manual = $this->makeManualInvoice(2);

        $this->get(route('counter.legal-notifications.download', $manual, false))->assertNotFound();
    }

    private function makeManualInvoice(int $consecutive): PersuasiveInvoice
    {
        return PersuasiveInvoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    private function useGenerationMode(PersuasiveInvoiceGenerationMode $mode): void
    {
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => $mode]);
    }
}
