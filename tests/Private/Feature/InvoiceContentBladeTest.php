<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class InvoiceContentBladeTest extends TenantTestCase
{
    use RefreshDatabase;

    private function generateInvoice(): Invoice
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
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

        return app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );
    }

    private function renderInvoiceContent(Invoice $invoice): string
    {
        $invoice->load('assessments.details.concept', 'assessments.record', 'property');

        return view('pdf.treasury.property-tax.partials.invoice-content', [
            'invoice' => $invoice,
            'property' => $invoice->property,
        ])->render();
    }

    public function test_administrative_charge_row_is_hidden_when_zero(): void
    {
        $invoice = $this->generateInvoice();
        // amount is 100 (predial only, no interest); administrative_charge is
        // already null since no Statute::administrative_charge was set.
        $this->assertNull($invoice->administrative_charge);

        $html = $this->renderInvoiceContent($invoice);

        $this->assertStringNotContainsString('Cargo administrativo', $html);
        $this->assertStringContainsString('100', $html);
    }

    public function test_administrative_charge_row_is_shown_and_formatted_as_whole_pesos_when_positive(): void
    {
        $invoice = $this->generateInvoice();
        $invoice->administrative_charge = 500.50;
        $invoice->save();

        $html = $this->renderInvoiceContent($invoice->fresh());

        $this->assertStringContainsString('Cargo administrativo', $html);
        // 500.50 rounds up (ceiling) to 501, not down to 500.
        $this->assertStringContainsString('501', $html);
        $this->assertStringNotContainsString('500,50', $html);
    }
}
