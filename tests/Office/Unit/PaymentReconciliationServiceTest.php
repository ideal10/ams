<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class PaymentReconciliationServiceTest extends TenantTestCase
{
    protected function generateInvoice(): Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => LocalDate::at()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => LocalDate::at()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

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
            PropertyRecord::whereIn('id', $recordIds)->whereNotNull('paid_at')->count(),
        );
    }

    public function test_mark_unpaid_clears_referenced_property_records(): void
    {
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');

        // Set the records paid directly (independent of markPaid) so this test
        // isolates markUnpaid's own propagation behavior.
        PropertyRecord::whereIn('id', $recordIds)->update(['paid_at' => now()]);
        $invoice->forceFill(['paid_at' => now()])->save();

        app(PaymentReconciliationService::class)->markUnpaid($invoice);

        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(
            0,
            PropertyRecord::whereIn('id', $recordIds)->whereNotNull('paid_at')->count(),
        );
    }

    public function test_mark_paid_does_not_overwrite_an_already_paid_property_record(): void
    {
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');

        PropertyRecord::whereIn('id', $recordIds)->update(['paid_at' => '2020-01-01 00:00:00']);

        app(PaymentReconciliationService::class)->markPaid($invoice);

        $record = PropertyRecord::whereIn('id', $recordIds)->first();
        $this->assertSame('2020-01-01 00:00:00', $record->paid_at->format('Y-m-d H:i:s'));
    }

    public function test_it_stays_paid_while_another_payment_stands_and_financiero_is_told(): void
    {
        Queue::fake();
        $invoice = $this->generateInvoice();
        $recordIds = $invoice->assessments()->pluck('record_id');
        PaymentReceipt::record($invoice, $invoice->amount);
        $second = PaymentReceipt::record($invoice, $invoice->amount);
        FinancieroPosting::query()->where('operation', FinancieroPostingOperation::SYNC)->update(['status' => FinancieroPostingStatus::POSTED]);

        $second->reverse();

        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(0, PropertyRecord::whereIn('id', $recordIds)->whereNull('paid_at')->count());
        $this->assertSame(1, FinancieroPosting::query()->where('operation', FinancieroPostingOperation::SYNC)->where('status', FinancieroPostingStatus::PENDING)->count());

        PaymentReceipt::query()->whereNull('reversed_at')->sole()->reverse();

        $this->assertNull($invoice->fresh()->paid_at);
    }
}
