<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroElectronicPaymentVoucherTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_posts_a_self_contained_payload_for_the_invoice(): void
    {
        Http::fake();

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);
        AssessmentDetail::forceCreate([
            'type' => 'property',
            'value' => 1000,
            'net_value' => 1000,
            'total' => 1000,
            'assessment_id' => $assessment->id,
        ]);
        $invoice->assessments()->attach($assessment);

        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'provider' => 'wompi',
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);

        app(FinancieroElectronicPaymentVoucher::class)->post($payment);

        Http::assertSent(function ($request) use ($payment) {
            return str_contains($request->url(), 'electronic-payment-voucher')
                && $request['electronic_payment_id'] === $payment->id
                && $request['payable_consecutive'] === 1
                && $request['cadastral_code'] === '01-02-03'
                && $request['amount'] === '1000.00'
                && $request['payment_provider'] === 'wompi'
                && (int) $request['assessments'][0]['fiscal_year'] === 2024
                && $request['assessments'][0]['details'][0]['type'] === 'property';
        });
    }

    public function test_never_throws_when_the_http_call_fails(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);

        app(FinancieroElectronicPaymentVoucher::class)->post($payment);

        $this->assertTrue(true);
    }
}
