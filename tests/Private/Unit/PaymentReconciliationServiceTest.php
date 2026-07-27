<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PaymentReconciliationService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PaymentReconciliationServiceTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function generateInvoice(): \App\Private\Models\Treasury\PropertyTax\Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        return app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
        );
    }

    public function test_mark_paid_propagates_to_referenced_property_records(): void
    {
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');

        app(PaymentReconciliationService::class)->markPaid($invoice);

        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(
            $recordIds->count(),
            \App\Private\Models\Treasury\PropertyRecord::whereIn('id', $recordIds)->whereNotNull('paid_at')->count(),
        );
    }

    public function test_mark_unpaid_clears_referenced_property_records(): void
    {
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');

        // Set the records paid directly (independent of markPaid) so this test
        // isolates markUnpaid's own propagation behavior.
        \App\Private\Models\Treasury\PropertyRecord::whereIn('id', $recordIds)->update(['paid_at' => now()]);
        $invoice->forceFill(['paid_at' => now()])->save();

        app(PaymentReconciliationService::class)->markUnpaid($invoice);

        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(
            0,
            \App\Private\Models\Treasury\PropertyRecord::whereIn('id', $recordIds)->whereNotNull('paid_at')->count(),
        );
    }

    public function test_mark_paid_does_not_overwrite_an_already_paid_property_record(): void
    {
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');

        \App\Private\Models\Treasury\PropertyRecord::whereIn('id', $recordIds)->update(['paid_at' => '2020-01-01 00:00:00']);

        app(PaymentReconciliationService::class)->markPaid($invoice);

        $record = \App\Private\Models\Treasury\PropertyRecord::whereIn('id', $recordIds)->first();
        $this->assertSame('2020-01-01 00:00:00', $record->paid_at->format('Y-m-d H:i:s'));
    }
}
