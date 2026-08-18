<?php

namespace Tests\Private\Unit;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use App\Private\Services\Treasury\ElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Private\Services\Treasury\WompiElectronicPaymentService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class ElectronicPaymentServiceTest extends TenantTestCase
{
    public function test_ecollect_can_create_electronic_payment(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'fake-session-token']),
            '*/createTransactionPayment' => Http::response(['ReturnCode' => 'SUCCESS', 'TicketId' => 'TICKET-001', 'eCollectUrl' => 'https://test1.e-collect.com/pay/TICKET-001']),
        ]);

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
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
            now: Carbon::parse('2026-02-01'),
        );

        $payment = ElectronicPayment::fromPayable($invoice, [
            'currency' => 'COP',
        ]);
        $payment->save();

        $settings = new ElectronicPaymentSetting([
            'type' => 'ecollect',
            'test_mode' => true,
            'entity_code' => '1076175',
            'api_key' => '484E347A41427768324B7676656F396867596276636B50514C79586547504450',
            'service_code' => '1001',
        ]);

        $ecollect_service = app(EcollectElectronicPaymentService::class, ['settings' => $settings]);

        $ecollect_service->createTransaction($payment);

        $this->assertNotEmpty($payment->service_data);
        $this->assertSame('create_transaction', $payment->service_data[0]['action']);
        $this->assertSame('SUCCESS', $payment->service_data[0]['data']['ReturnCode']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'createTransactionPayment')
            && $request['TransValue'] === '100');
    }

    // Note: WompiElectronicPaymentService::PRODUCTION_ENDPOINT/TEST_ENDPOINT are
    // still empty-string placeholders (pre-existing, unrelated to Money handling)
    // — the service cannot make a real or faked HTTP call yet, so its TransValue
    // payload (App\Private\Services\Treasury\WompiElectronicPaymentService::createElectronicPayment())
    // can't be exercised end-to-end here. The conversion itself
    // (MoneyFactory::toWholeUnitCentsString()) is covered by MoneyFactoryTest.

    public function test_ecollect_service_throws_on_wrong_settings_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $settings = new ElectronicPaymentSetting(['type' => 'wompi', 'test_mode' => true]);
        app(EcollectElectronicPaymentService::class, ['settings' => $settings]);
    }

    public function test_wompi_service_throws_on_wrong_settings_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $settings = new ElectronicPaymentSetting(['type' => 'ecollect', 'test_mode' => true]);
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

    public function test_orchestrator_resolve_service_returns_ecollect_instance(): void
    {
        $setting = new ElectronicPaymentSetting(['type' => 'ecollect', 'test_mode' => true, 'settings' => ['entity_code' => 'X', 'api_key' => 'Y', 'service_code' => 'Z']]);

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
        Http::fake();

        $property = PropertyFactory::new()->create();
        $invoice = \App\Private\Models\Treasury\PropertyTax\Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => \App\Private\Enums\Treasury\TransactionStatus::PROCESSING,
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => \App\Private\Models\Treasury\PropertyTax\Invoice::class,
        ]);

        $payment->updateStatus(\App\Private\Enums\Treasury\TransactionStatus::SUCCEEDED);

        Http::assertSentCount(1);

        // Repeating the same terminal status should not re-fire the voucher.
        $payment->updateStatus(\App\Private\Enums\Treasury\TransactionStatus::SUCCEEDED);

        Http::assertSentCount(1);
    }

    public function test_update_status_does_not_post_a_voucher_for_a_non_terminal_transition(): void
    {
        Http::fake();

        $property = PropertyFactory::new()->create();
        $invoice = \App\Private\Models\Treasury\PropertyTax\Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $payment = ElectronicPayment::create([
            'status' => \App\Private\Enums\Treasury\TransactionStatus::CREATED,
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => \App\Private\Models\Treasury\PropertyTax\Invoice::class,
        ]);

        $payment->updateStatus(\App\Private\Enums\Treasury\TransactionStatus::PROCESSING);

        Http::assertNothingSent();
    }
}
