<?php

namespace Tests\Public\Feature;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Events\ElectronicPaymentStatusUpdated;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Http\Controllers\Api\EcollectWebhookController;
use App\Private\Http\Controllers\Api\WompiWebhookController;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Public\Http\Controllers\Page\ElectronicPaymentController;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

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

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        InterestRate::create([
            'applies_in_year' => now()->year,
            'applies_in_month' => now()->month,
            'late_rate' => 1,
            'current_rate' => 1,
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

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        InterestRate::create([
            'applies_in_year' => now()->year,
            'applies_in_month' => now()->month,
            'late_rate' => 1,
            'current_rate' => 1,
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
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/verifySessionToken' => Http::response(['ReturnCode' => 'SUCCESS']),
        ]);

        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 100,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);

        $request = Request::create('/webhook', 'POST', [
            'SessionToken' => 'ecollect-session-token',
            'TicketId' => 'TICKET-001',
            'TranState' => 'OK',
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
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);

        // Verify service_data was persisted
        $serviceData = $payment->fresh()->service_data;
        $this->assertNotEmpty($serviceData);
        $this->assertSame('update_transaction', $serviceData[0]['action']);
    }

    public function test_webhook_rejects_invalid_session_token(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/verifySessionToken' => Http::response(['ReturnCode' => 'FAIL_SESSIONNOTFOUND']),
        ]);

        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 100,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);

        $request = Request::create('/webhook', 'POST', [
            'SessionToken' => 'invalid-token',
            'TicketId' => 'TICKET-001',
            'TranState' => 'OK',
            'TransValue' => 100,
        ]);

        $setting = $this->makeEcollectSetting();
        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $response = $service->updateTransaction($payment, $request);

        $this->assertSame('FAIL_SYSTEM', $response->getData()->ReturnCode);
        // Status must not have changed
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
    }

    public function test_webhook_returns_fail_on_invalid_payload(): void
    {
        $request = Request::create('/webhook', 'POST', []);

        $setting = $this->makeEcollectSetting();
        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $response = $service->updateTransaction(null, $request);

        $this->assertSame('FAIL_SYSTEM', $response->getData()->ReturnCode);
    }

    public function test_initiate_controller_returns_payment_url(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'fake-token']),
            '*/createTransactionPayment' => Http::response([
                'ReturnCode' => 'SUCCESS',
                'TicketId' => 'TICKET-HTTP-001',
                'eCollectUrl' => 'https://test1.e-collect.com/pay/TICKET-HTTP-001',
            ]),
        ]);

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'test_mode' => true,
            'settings' => ['entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $property = $this->makePropertyWithStatute();
        $request = Request::create('/pagar', 'POST', ['years' => [2026], 'service_type' => 'ecollect']);

        $controller = app(ElectronicPaymentController::class);
        $response = $controller->initiate($request, $property);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('https://test1.e-collect.com/pay/TICKET-HTTP-001', $response->getData(true)['payment_url']);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-HTTP-001',
            'status' => TransactionStatus::PROCESSING->value,
        ]);
    }

    public function test_initiate_controller_returns_422_when_no_active_setting(): void
    {
        $property = $this->makePropertyWithStatute();
        $request = Request::create('/pagar', 'POST', ['years' => [2026], 'service_type' => 'ecollect']);

        $controller = app(ElectronicPaymentController::class);
        $response = $controller->initiate($request, $property);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertArrayHasKey('error', $response->getData(true));
    }

    public function test_initiate_controller_returns_generic_json_error_on_calculation_failure(): void
    {
        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'test_mode' => true,
            'settings' => ['entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $property = $this->makePropertyWithStatute();
        $request = Request::create('/pagar', 'POST', ['years' => [2026], 'service_type' => 'ecollect']);

        $this->mock(PropertyTaxDocumentGenerationService::class)
            ->shouldReceive('findPendingInvoiceOverlappingYears')
            ->andReturn(null)
            ->shouldReceive('generateAndPersistInvoiceForProperty')
            ->andThrow(new PropertyTaxCalculationException('exceptions.private.treasury.no_applicable_interest_rate'));

        $controller = app(ElectronicPaymentController::class);
        $response = $controller->initiate($request, $property);

        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(true);
        $this->assertSame(__('exceptions.generic.public'), $body['error']);
        $this->assertStringNotContainsString('Exception', $body['error']);
        $this->assertStringNotContainsString('interés', $body['error']);
    }

    public function test_webhook_controller_resolves_payment_by_service_transaction_id(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/verifySessionToken' => Http::response(['ReturnCode' => 'SUCCESS']),
        ]);

        Event::fake([ElectronicPaymentStatusUpdated::class]);

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'test_mode' => true,
            'settings' => ['entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 5000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 5000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);
        $payment->setServiceTransactionId('TICKET-HOOK-001');

        $request = Request::create('/webhook', 'POST', [
            'SessionToken' => 'ecollect-session-token',
            'TicketId' => 'TICKET-HOOK-001',
            'TranState' => 'OK',
            'TransValue' => 5000,
            'PayCurrency' => 'COP',
        ]);

        $controller = app(EcollectWebhookController::class);
        $response = $controller($request, $payment);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('SUCCESS', $response->getData()->ReturnCode);
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
    }

    public function test_wompi_webhook_controller_is_invocable(): void
    {
        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 100,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => Invoice::class,
        ]);

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'wompi',
            'is_active' => true,
            'test_mode' => true,
            'settings' => ['entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $request = Request::create('/webhook', 'POST', []);

        $controller = app(WompiWebhookController::class);
        $response = $controller($request, $payment);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('SUCCESS', $response->getData()->ReturnCode);
    }
}
