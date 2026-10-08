<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\PropertyTax\PaymentReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PaymentReceiptControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    private function payInvoice(int $consecutive): void
    {
        $this->postJson(route('private.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => $consecutive,
            'amount' => 1000,
        ])->assertCreated();
    }

    public function test_store_records_a_receipt_and_marks_the_invoice_paid(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);

        $response = $this->postJson(route('private.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1000,
        ]);

        $response->assertCreated()->assertJsonPath('consecutive', 1);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_receipts_get_consecutive_numbers_in_sequence(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeInvoice(consecutive: 7);
        $this->makeInvoice(consecutive: 8);

        $this->payInvoice(7);
        $this->payInvoice(8);

        $this->assertSame([1, 2], PaymentReceipt::orderBy('consecutive')->pluck('consecutive')->all());
    }

    public function test_store_requires_an_existing_invoice_and_the_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->postJson(route('private.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 99, 'amount' => 10])
            ->assertUnprocessable();

        $this->actAsFinanciero(['property-tax:read']);
        $this->makeInvoice(consecutive: 7);
        $this->postJson(route('private.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 7, 'amount' => 10])
            ->assertForbidden();
    }

    public function test_destroy_reverses_the_receipt_and_unmarks_the_invoice(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);
        $this->payInvoice(7);

        $this->deleteJson(route('private.api.financiero.property-tax.payment-receipts.destroy', 1))->assertOk();

        $this->assertNotNull(PaymentReceipt::first()->reversed_at);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_destroy_for_invoice_reverses_its_latest_active_receipt(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);
        $this->payInvoice(7);

        $this->deleteJson(route('private.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 7))->assertOk();

        $this->assertNotNull(PaymentReceipt::first()->reversed_at);
        $this->assertNull($invoice->fresh()->paid_at);

        $this->deleteJson(route('private.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 7))->assertNotFound();
    }
}
