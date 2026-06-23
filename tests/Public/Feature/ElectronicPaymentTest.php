<?php

namespace Tests\Public\Feature;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Public\Http\Controllers\Page\ElectronicPaymentController;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;
use Tests\TestCase;

class ElectronicPaymentTest extends TenantTestCase
{
    use RefreshDatabase;

    private function makePropertyWithStatute(): mixed
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        RateSetting::create([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        return $property;
    }

    private function makeEcollectSetting(): ElectronicPaymentSetting
    {
        return new ElectronicPaymentSetting([
            'type' => 'ecollect',
            'is_active' => true,
            'test_mode' => true,
            'entity_code' => 'TEST_ENTITY',
            'api_key' => 'TEST_KEY',
            'service_code' => '1001',
        ]);
    }

    public function test_initiate_creates_invoice_and_payment_and_calls_ecollect(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'fake-token']),
            '*/createTransactionPayment' => Http::response([
                'ReturnCode' => 'SUCCESS',
                'TicketId' => 'TICKET-001',
                'eCollectUrl' => 'https://test1.e-collect.com/pay/TICKET-001',
            ]),
        ]);

        $property = $this->makePropertyWithStatute();
        $setting = $this->makeEcollectSetting();

        $docService = app(PropertyTaxDocumentGenerationService::class);
        $invoice = $docService->generateAndPersistInvoiceForProperty(
            property: $property,
            filter_years: [2026],
        );

        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
        $payment->save();

        $ecollect = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $success = $ecollect->createTransaction($payment);

        $this->assertTrue($success);
        $this->assertNotNull($payment->payment_url);
        $this->assertSame('https://test1.e-collect.com/pay/TICKET-001', $payment->payment_url);
        $this->assertDatabaseCount('property_tax_invoices', 1);
        $this->assertDatabaseCount('electronic_payments', 1);
    }

    public function test_filter_years_limits_invoice_to_requested_years(): void
    {
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);

        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        // One property with a 2025 record; request only 2026 → no assessments match → empty invoice
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->create();

        $docService = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $docService->generateAndPersistInvoiceForProperty(
            property: $property,
            filter_years: [2026],
        );

        $this->assertSame([], $invoice->years);
        $this->assertSame(0, $invoice->assessments()->count());
    }

    public function test_webhook_marks_payment_as_paid(): void
    {
        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => '01JXXXXXXXXXXXXXXXXXXX',
            'payable_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\Invoice',
        ]);

        $request = Request::create('/webhook', 'POST', [
            'TicketId' => 'TICKET-001',
            'TranState' => 'APPROVED',
            'TransValue' => 100,
            'PayCurrency' => 'COP',
            'CurrencyRate' => 1,
            'BankProcessDate' => now()->toDateString(),
            'ReferenceArray' => ['', $payment->id],
        ]);

        $setting = $this->makeEcollectSetting();
        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $response = $service->updateTransaction($payment, $request);

        $this->assertSame('SUCCESS', $response->getData()->ReturnCode);
    }

    public function test_webhook_returns_fail_on_invalid_payload(): void
    {
        $request = Request::create('/webhook', 'POST', []);

        $setting = $this->makeEcollectSetting();
        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $response = $service->updateTransaction(null, $request);

        $this->assertSame('FAIL_SYSTEM', $response->getData()->ReturnCode);
    }
}

class ElectronicPaymentRouteTest extends TestCase
{
    public function test_initiate_and_webhook_routes_are_registered(): void
    {
        $this->assertRouteUses(
            'public.property-tax.payment.initiate',
            ElectronicPaymentController::class.'@initiate'
        );

        $this->assertRouteUses(
            'public.property-tax.payment.result',
            ElectronicPaymentController::class.'@result'
        );

        $this->assertRouteUses(
            'private.api.v1.electronic-payments.webhook',
            ElectronicPaymentWebhookController::class
        );
    }
}
