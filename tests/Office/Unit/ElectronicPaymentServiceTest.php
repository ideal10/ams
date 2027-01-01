<?php

namespace Tests\Office\Unit;

use App\Enums\TenantFeature;
use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\EntityElectronicPaymentSetting;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\EcollectElectronicPaymentService;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Services\Treasury\WompiElectronicPaymentService;
use App\Office\Support\LocalDate;
use Carbon\Carbon;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

class ElectronicPaymentServiceTest extends TenantTestCase
{
    use MakesYearAmounts;

    public function test_ecollect_can_create_electronic_payment(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'fake-session-token']),
            '*/createTransactionPayment' => Http::response(['ReturnCode' => 'SUCCESS', 'TicketId' => 'TICKET-001', 'eCollectUrl' => 'https://test1.e-collect.com/pay/TICKET-001']),
        ]);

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

        InterestRate::create([
            'applies_in_year' => 2026,
            'applies_in_month' => 2,
            'late_rate' => 1,
            'current_rate' => 1,
        ]);

        $invoice_service = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $invoice_service->generateAndPersistInvoiceForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $payment = ElectronicPayment::fromPayable($invoice, [
            'currency' => 'COP',
        ]);
        $payment->save();

        $settings = new ElectronicPaymentSetting([
            'type' => 'ecollect',
            'settings' => [
                'test_mode' => true,
                'entity_code' => '1076175',
                'api_key' => '484E347A41427768324B7676656F396867596276636B50514C79586547504450',
                'service_code' => '1001',
            ],
        ]);

        $ecollect_service = app(EcollectElectronicPaymentService::class, ['settings' => $settings]);

        $ecollect_service->createTransaction($payment);

        $this->assertNotEmpty($payment->service_data);
        $this->assertSame('create_transaction', $payment->service_data[0]['action']);
        $this->assertSame('SUCCESS', $payment->service_data[0]['data']['ReturnCode']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'createTransactionPayment')
            && $request['TransValue'] === '100'
            && $request['EntityCode'] === '1076175'
            && $request['SrvCode'] === '1001');
    }

    public function test_wompi_can_create_electronic_payment(): void
    {
        Http::fake();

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

        InterestRate::create([
            'applies_in_year' => 2026,
            'applies_in_month' => 2,
            'late_rate' => 1,
            'current_rate' => 1,
        ]);

        $invoice_service = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $invoice_service->generateAndPersistInvoiceForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
        $payment->save();
        $payment->setRedirectUrl('https://ams.test/payment-result');

        $settings = new ElectronicPaymentSetting([
            'type' => 'wompi',
            'settings' => [
                'test_mode' => true,
                'public_key' => 'pub_test_abc123',
                'integrity_secret' => 'test_integrity_secret',
            ],
        ]);

        $wompi_service = app(WompiElectronicPaymentService::class, ['settings' => $settings]);

        $success = $wompi_service->createTransaction($payment);

        $this->assertTrue($success);
        $this->assertStringStartsWith('https://checkout.wompi.co/p/?', $payment->payment_url);

        parse_str(parse_url($payment->payment_url, PHP_URL_QUERY), $query);

        $this->assertSame('pub_test_abc123', $query['public-key']);
        $this->assertSame('10000', $query['amount-in-cents']);
        $this->assertSame('COP', $query['currency']);
        $this->assertSame($payment->id, $query['reference']);
        $this->assertSame(
            hash('sha256', $payment->id.'10000'.'COP'.'test_integrity_secret'),
            $query['signature:integrity']
        );

        // Unlike eCollect, initiating a Wompi payment never calls out to Wompi
        // (the invoice it creates is mirrored to Financiero, which is a different call).
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'wompi'));
    }

    public function test_wompi_webhook_marks_payment_as_paid_with_valid_checksum(): void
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
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $eventsSecret = 'test_events_secret';
        $request = $this->makeWompiWebhookRequest($payment->id, 'APPROVED', $eventsSecret);

        $settings = new ElectronicPaymentSetting(['type' => 'wompi', 'settings' => ['test_mode' => true, 'events_secret' => $eventsSecret]]);
        $service = app(WompiElectronicPaymentService::class, ['settings' => $settings]);

        $response = $service->updateTransaction($payment, $request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertSame('TXN-001', $payment->fresh()->service_transaction_id);
    }

    public function test_wompi_webhook_rejects_invalid_checksum(): void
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
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $request = $this->makeWompiWebhookRequest($payment->id, 'APPROVED', 'correct-secret');

        $settings = new ElectronicPaymentSetting(['type' => 'wompi', 'settings' => ['test_mode' => true, 'events_secret' => 'a-different-secret']]);
        $service = app(WompiElectronicPaymentService::class, ['settings' => $settings]);

        $response = $service->updateTransaction($payment, $request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
    }

    public function test_wompi_webhook_rejects_reference_mismatch(): void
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
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $eventsSecret = 'test_events_secret';
        $request = $this->makeWompiWebhookRequest('some-other-payment-id', 'APPROVED', $eventsSecret);

        $settings = new ElectronicPaymentSetting(['type' => 'wompi', 'settings' => ['test_mode' => true, 'events_secret' => $eventsSecret]]);
        $service = app(WompiElectronicPaymentService::class, ['settings' => $settings]);

        $response = $service->updateTransaction($payment, $request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
    }

    private function makeWompiWebhookRequest(string $reference, string $status, string $eventsSecret, int $amountInCents = 10000): Request
    {
        $timestamp = now()->timestamp;
        $data = [
            'transaction' => [
                'id' => 'TXN-001',
                'status' => $status,
                'reference' => $reference,
                'amount_in_cents' => $amountInCents,
            ],
        ];
        $properties = ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'];

        $checksum = hash('sha256', $data['transaction']['id'].$data['transaction']['status'].$data['transaction']['amount_in_cents'].$timestamp.$eventsSecret);

        return Request::create('/webhook', 'POST', [
            'event' => 'transaction.updated',
            'data' => $data,
            'signature' => [
                'properties' => $properties,
                'timestamp' => $timestamp,
                'checksum' => $checksum,
            ],
            'sent_at' => now()->toIso8601String(),
        ]);
    }

    public function test_ecollect_service_throws_on_wrong_settings_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $settings = new ElectronicPaymentSetting(['type' => 'wompi']);
        app(EcollectElectronicPaymentService::class, ['settings' => $settings]);
    }

    public function test_wompi_service_throws_on_wrong_settings_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $settings = new ElectronicPaymentSetting(['type' => 'ecollect']);
        app(WompiElectronicPaymentService::class, ['settings' => $settings]);
    }

    public function test_orchestrator_available_settings_returns_active_only(): void
    {
        $tenantId = tenant()->id;

        tenancy()->central(function () use ($tenantId) {
            ElectronicPaymentSetting::create(['tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => true, 'settings' => []]);
            ElectronicPaymentSetting::create(['tenant_id' => $tenantId, 'type' => 'wompi', 'is_active' => false, 'settings' => []]);
        });

        $settings = app(ElectronicPaymentService::class)->availableSettings();

        $this->assertCount(1, $settings);
        $this->assertSame('ecollect', $settings->first()->type);
    }

    public function test_orchestrator_available_settings_deduplicates_by_type(): void
    {
        $tenantId = tenant()->id;

        tenancy()->central(function () use ($tenantId) {
            ElectronicPaymentSetting::create(['tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => true, 'settings' => []]);
            ElectronicPaymentSetting::create(['tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => true, 'settings' => []]);
        });

        $settings = app(ElectronicPaymentService::class)->availableSettings();

        $this->assertCount(1, $settings);
    }

    public function test_orchestrator_latest_setting_for_type_returns_null_when_inactive(): void
    {
        $tenantId = tenant()->id;

        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => false, 'settings' => [],
        ]));

        $result = app(ElectronicPaymentService::class)->latestSettingForType('ecollect');

        $this->assertNull($result);
    }

    public function test_central_writes_are_copied_into_the_tenant_database(): void
    {
        $tenantId = tenant()->id;

        $setting = tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => true, 'settings' => ['entity_code' => 'E1'],
        ]));

        $copy = DB::table('electronic_payment_settings')->where('id', $setting->id)->first();
        $this->assertSame('ecollect', $copy->type);
        $this->assertSame(['entity_code' => 'E1'], json_decode($copy->settings, true));

        tenancy()->central(fn () => $setting->update(['is_active' => false]));
        $this->assertSame(0, (int) DB::table('electronic_payment_settings')->where('id', $setting->id)->value('is_active'));

        tenancy()->central(fn () => $setting->delete());
        $this->assertNotNull(DB::table('electronic_payment_settings')->where('id', $setting->id)->value('deleted_at'));

        tenancy()->central(fn () => $setting->restore());
        $this->assertNull(DB::table('electronic_payment_settings')->where('id', $setting->id)->value('deleted_at'));

        tenancy()->central(fn () => $setting->forceDelete());
        $this->assertFalse(DB::table('electronic_payment_settings')->where('id', $setting->id)->exists());
    }

    public function test_the_orchestrator_reads_the_tenant_copy_once_tenant_settings_is_on(): void
    {
        $tenantId = tenant()->id;
        $setting = tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId, 'type' => 'ecollect', 'is_active' => true, 'settings' => ['entity_code' => 'CENTRAL'],
        ]));
        // Make the copies differ, to see which one is read.
        DB::table('electronic_payment_settings')->where('id', $setting->id)->update(['settings' => json_encode(['entity_code' => 'TENANT'])]);

        $this->assertSame('CENTRAL', app(ElectronicPaymentService::class)->latestSettingForType('ecollect')->entity_code);

        $this->enableTenantFeatures(TenantFeature::TenantSettings);

        $read = app(ElectronicPaymentService::class)->latestSettingForType('ecollect');
        $this->assertInstanceOf(EntityElectronicPaymentSetting::class, $read);
        $this->assertSame('TENANT', $read->entity_code);
        $this->assertSame('TENANT', app(ElectronicPaymentService::class)->availableSettings()->sole()->entity_code);
    }

    public function test_orchestrator_resolve_service_returns_ecollect_instance(): void
    {
        $setting = new ElectronicPaymentSetting(['type' => 'ecollect', 'settings' => ['test_mode' => true, 'entity_code' => 'X', 'api_key' => 'Y', 'service_code' => 'Z']]);

        $service = app(ElectronicPaymentService::class)->resolveService($setting);

        $this->assertInstanceOf(EcollectElectronicPaymentService::class, $service);
    }

    public function test_orchestrator_resolve_service_throws_on_unknown_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $setting = new ElectronicPaymentSetting(['type' => 'unknown', 'settings' => []]);
        app(ElectronicPaymentService::class)->resolveService($setting);
    }

    public function test_update_status_posts_the_financiero_voucher_once_on_succeeded_transition(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'year_amounts' => $this->yearAmounts(1000, 2026),
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertVoucherPosted(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'property-tax-liquidation-state') && $request['state'] === 'P');

        // Repeating the same terminal status should not re-fire the voucher.
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertVoucherPosted(1);
    }

    public function test_update_status_does_not_post_a_voucher_for_a_non_terminal_transition(): void
    {
        Http::fake();

        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'year_amounts' => $this->yearAmounts(1000, 2026),
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => TransactionStatus::CREATED,
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $payment->updateStatus(TransactionStatus::PROCESSING);

        Http::assertNothingSent();
    }

    private function makeProcessingInvoicePayment(int $amount = 100): ElectronicPayment
    {
        $invoice = Invoice::create([
            'consecutive' => 1,
            'amount' => $amount,
            'year_amounts' => $this->yearAmounts((int) $amount, 2026),
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        return ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => $amount,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);
    }

    public function test_wompi_webhook_rejects_an_approved_amount_that_differs_from_the_payment(): void
    {
        Http::fake();

        $payment = $this->makeProcessingInvoicePayment(100);
        $eventsSecret = 'test_events_secret';
        $request = $this->makeWompiWebhookRequest($payment->id, 'APPROVED', $eventsSecret, amountInCents: 5000);

        $settings = new ElectronicPaymentSetting(['type' => 'wompi', 'settings' => ['test_mode' => true, 'events_secret' => $eventsSecret]]);
        $response = app(WompiElectronicPaymentService::class, ['settings' => $settings])->updateTransaction($payment, $request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
        $this->assertNull($payment->payable->fresh()->paid_at);
        Http::assertNothingSent();
    }

    private function ecollectWebhook(ElectronicPayment $payment, string $transValue): JsonResponse
    {
        Http::fake(['*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'st']), '*/verifySessionToken' => Http::response(['ReturnCode' => 'SUCCESS'])]);

        $settings = new ElectronicPaymentSetting(['type' => 'ecollect', 'settings' => ['test_mode' => true, 'entity_code' => '1', 'api_key' => 'k', 'service_code' => '1']]);

        return app(EcollectElectronicPaymentService::class, ['settings' => $settings])->updateTransaction($payment, Request::create('/webhook', 'POST', [
            'SessionToken' => 'token',
            'TicketId' => 'TICKET-9',
            'TranState' => 'OK',
            'TransValue' => $transValue,
        ]));
    }

    public function test_ecollect_webhook_rejects_an_ok_amount_that_differs_from_the_payment(): void
    {
        $payment = $this->makeProcessingInvoicePayment(100);

        $response = $this->ecollectWebhook($payment, '5');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(TransactionStatus::PROCESSING, $payment->fresh()->status);
        $this->assertNull($payment->payable->fresh()->paid_at);
    }

    public function test_ecollect_webhook_marks_the_payment_paid_when_the_amount_matches(): void
    {
        $payment = $this->makeProcessingInvoicePayment(100);

        $response = $this->ecollectWebhook($payment, '100');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertNotNull($payment->payable->fresh()->paid_at);
    }

    public function test_update_status_reads_the_stored_status_so_a_stale_copy_cannot_settle_twice(): void
    {
        Http::fake();

        $payment = $this->makeProcessingInvoicePayment(1000);
        $staleCopy = ElectronicPayment::find($payment->id);

        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->assertVoucherPosted(1);

        // The second notification loaded its copy before the first one committed.
        $staleCopy->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertVoucherPosted(1);
    }

    /**
     * A succeeded payment also syncs the invoice's Financiero liquidation mirror, so the voucher is counted on its own.
     */
    private function assertVoucherPosted(int $times): void
    {
        $this->assertCount($times, Http::recorded(fn ($request) => str_contains($request->url(), 'electronic-payment-voucher')));
    }
}
