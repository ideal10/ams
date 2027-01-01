<?php

namespace Tests\Counter\Feature;

use App\Counter\Http\Controllers\Page\ElectronicPaymentController;
use App\Events\ElectronicPaymentStatusUpdated;
use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Http\Controllers\Api\EcollectWebhookController;
use App\Office\Http\Controllers\Api\WompiWebhookController;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\EcollectElectronicPaymentService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class ElectronicPaymentTest extends TenantTestCase
{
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
            'applies_in_year' => LocalDate::at()->year,
            'applies_in_month' => LocalDate::at()->month,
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
            'settings' => [
                'test_mode' => true,
                'entity_code' => 'TEST_ENTITY',
                'api_key' => 'TEST_KEY',
                'service_code' => '1001',
            ],
        ]);
    }

    /**
     * @return array{public_key: string, private_key: string, integrity_secret: string, events_secret: string}
     */
    private function makeWompiCredentials(): array
    {
        return [
            'public_key' => 'pub_test_abc123',
            'private_key' => 'prv_test_abc123',
            'integrity_secret' => 'test_integrity_secret',
            'events_secret' => 'test_events_secret',
        ];
    }

    private function makeWompiWebhookRequest(string $reference, string $status, string $eventsSecret): Request
    {
        return Request::create('/webhook', 'POST', $this->makeWompiWebhookPayload($reference, $status, $eventsSecret));
    }

    /**
     * @return array<string, mixed>
     */
    private function makeWompiWebhookPayload(string $reference, string $status, string $eventsSecret): array
    {
        $timestamp = now()->timestamp;
        $data = [
            'transaction' => [
                'id' => 'WOMPI-TXN-001',
                'status' => $status,
                'reference' => $reference,
                'amount_in_cents' => 500000,
            ],
        ];
        $properties = ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'];

        $checksum = hash('sha256', $data['transaction']['id'].$data['transaction']['status'].$data['transaction']['amount_in_cents'].$timestamp.$eventsSecret);

        return [
            'event' => 'transaction.updated',
            'data' => $data,
            'signature' => [
                'properties' => $properties,
                'timestamp' => $timestamp,
                'checksum' => $checksum,
            ],
            'sent_at' => now()->toIso8601String(),
        ];
    }

    /**
     * A payment waiting for its gateway, with that gateway configured.
     */
    private function makePendingGatewayPayment(string $gateway): ElectronicPayment
    {
        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 5000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $tenantId = tenant()->id;
        $settings = $gateway === 'wompi'
            ? ['test_mode' => true, ...$this->makeWompiCredentials()]
            : ['test_mode' => true, 'entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'];

        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => $gateway,
            'is_active' => true,
            'settings' => $settings,
        ]));

        return ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'provider' => $gateway,
            'amount' => 5000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => $invoice->getMorphClass(),
        ]);
    }

    /**
     * Sends the gateway's approval of the payment to the address under the
     * given prefix. A forged one fails the gateway's own check.
     */
    private function sendGatewayNotice(string $prefix, ElectronicPayment $payment, bool $forged = false): TestResponse
    {
        $gateway = $payment->provider;

        if ($gateway === 'wompi') {
            $secret = $forged ? 'wrong-secret' : $this->makeWompiCredentials()['events_secret'];
            $notice = $this->makeWompiWebhookPayload($payment->id, 'APPROVED', $secret);
        } else {
            Http::fake([
                '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
                '*/verifySessionToken' => Http::response(['ReturnCode' => $forged ? 'FAIL_SESSIONNOTFOUND' : 'SUCCESS']),
            ]);

            $notice = [
                'SessionToken' => 'ecollect-session-token',
                'TicketId' => 'TICKET-001',
                'TranState' => 'OK',
                'TransValue' => 5000,
                'PayCurrency' => 'COP',
            ];
        }

        return $this->postJson("/{$prefix}/api/v1/electronic-payments/{$gateway}/{$payment->id}/webhook", $notice);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function gateways(): array
    {
        return ['eCollect' => ['ecollect'], 'Wompi' => ['wompi']];
    }

    #[DataProvider('gateways')]
    public function test_notice_on_the_pre_rename_address_marks_the_payment_as_paid(string $gateway): void
    {
        $payment = $this->makePendingGatewayPayment($gateway);

        $this->sendGatewayNotice('private', $payment)->assertOk();

        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertNotNull($payment->payable->fresh()->paid_at);
    }

    #[DataProvider('gateways')]
    public function test_forged_notice_is_rejected_alike_on_both_addresses(string $gateway): void
    {
        $payment = $this->makePendingGatewayPayment($gateway);

        $onCurrent = $this->sendGatewayNotice('office', $payment, forged: true)->assertStatus(422);
        $onPreRename = $this->sendGatewayNotice('private', $payment, forged: true)->assertStatus(422);

        $this->assertSame($onCurrent->json(), $onPreRename->json());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
        $this->assertNull($payment->payable->fresh()->paid_at);
    }

    #[DataProvider('gateways')]
    public function test_same_notice_on_both_addresses_settles_the_payment_once(string $gateway): void
    {
        $payment = $this->makePendingGatewayPayment($gateway);

        $this->sendGatewayNotice('private', $payment)->assertOk();
        $paidAt = $payment->payable->fresh()->paid_at;
        $processedAt = $payment->fresh()->processed_at;

        $this->travel(1)->hours();
        $this->sendGatewayNotice('office', $payment)->assertOk();

        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertEquals($paidAt, $payment->payable->fresh()->paid_at);
        $this->assertEquals($processedAt, $payment->fresh()->processed_at);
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
        Http::assertSent(fn ($sent): bool => str_ends_with(
            $sent['URLResponse'] ?? '',
            "/office/api/v1/electronic-payments/ecollect/{$payment->id}/webhook",
        ));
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
            'applies_in_year' => LocalDate::at()->year,
            'applies_in_month' => LocalDate::at()->month,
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
            'payable_type' => (new Invoice)->getMorphClass(),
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
            'payable_type' => (new Invoice)->getMorphClass(),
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
            'settings' => ['test_mode' => true, 'entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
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
            'settings' => ['test_mode' => true, 'entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $property = $this->makePropertyWithStatute();
        $request = Request::create('/pagar', 'POST', ['years' => [2026], 'service_type' => 'ecollect']);

        $this->mock(PropertyTaxDocumentGenerationService::class)
            ->shouldReceive('findPendingInvoiceOverlappingYears')
            ->andReturn(null)
            ->shouldReceive('generateAndPersistInvoiceForProperty')
            ->andThrow(new PropertyTaxCalculationException('exceptions.office.treasury.no_applicable_interest_rate'));

        $controller = app(ElectronicPaymentController::class);
        $response = $controller->initiate($request, $property);

        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(true);
        $this->assertSame(__('exceptions.generic.counter'), $body['error']);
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
            'settings' => ['test_mode' => true, 'entity_code' => 'TEST_ENTITY', 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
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
            'payable_type' => (new Invoice)->getMorphClass(),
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

    public function test_wompi_webhook_controller_marks_payment_as_paid(): void
    {
        Event::fake([ElectronicPaymentStatusUpdated::class]);

        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 5000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'provider' => 'wompi',
            'amount' => 5000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $tenantId = tenant()->id;
        $wompiCredentials = $this->makeWompiCredentials();
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'wompi',
            'is_active' => true,
            'settings' => ['test_mode' => true, ...$wompiCredentials],
        ]));

        $request = $this->makeWompiWebhookRequest($payment->id, 'APPROVED', $wompiCredentials['events_secret']);

        $controller = app(WompiWebhookController::class);
        $response = $controller($request, $payment);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertSame('WOMPI-TXN-001', $payment->fresh()->service_transaction_id);
    }

    public function test_wompi_webhook_controller_rejects_bad_checksum(): void
    {
        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => 100,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'provider' => 'wompi',
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $tenantId = tenant()->id;
        $wompiCredentials = $this->makeWompiCredentials();
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'wompi',
            'is_active' => true,
            'settings' => ['test_mode' => true, ...$wompiCredentials],
        ]));

        $request = $this->makeWompiWebhookRequest($payment->id, 'APPROVED', 'wrong-secret');

        $controller = app(WompiWebhookController::class);
        $response = $controller($request, $payment);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
    }

    public function test_initiate_controller_returns_payment_url_for_wompi(): void
    {
        Http::fake();

        $tenantId = tenant()->id;
        $wompiCredentials = $this->makeWompiCredentials();
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'wompi',
            'is_active' => true,
            'settings' => ['test_mode' => true, ...$wompiCredentials],
        ]));

        $property = $this->makePropertyWithStatute();
        $request = Request::create('/pagar', 'POST', ['years' => [2026], 'service_type' => 'wompi']);

        $controller = app(ElectronicPaymentController::class);
        $response = $controller->initiate($request, $property);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('https://checkout.wompi.co/p/?', $response->getData(true)['payment_url']);
        $this->assertDatabaseHas('electronic_payments', [
            'provider' => 'wompi',
            'status' => TransactionStatus::PROCESSING->value,
        ]);

        // Unlike eCollect, initiating a Wompi payment never calls out to Wompi
        // (the invoice still syncs with Financiero, which is not the provider).
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'wompi.co'));
    }
}
