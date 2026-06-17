<?php

namespace Tests\Private\Unit;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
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
            '*/createTransactionPayment' => Http::response(['ReturnCode' => 'SUCCESS', 'TicketId' => 'TICKET-001']),
        ]);

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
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

        $invoice_service = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $invoice_service->generateAndPersistInvoiceForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01'),
        );

        $payment = ElectronicPayment::fromPayable($invoice, [
            'currency' => 'COP',
        ]);

        $settings = new ElectronicPaymentSetting([
            'type' => 'ecollect',
            'test_mode' => true,
            'entity_code' => '1076175',
            'api_key' => '484E347A41427768324B7676656F396867596276636B50514C79586547504450',
            'service_code' => '1001',
        ]);

        $ecollect_service = app(EcollectElectronicPaymentService::class, ['settings' => $settings]);

        $ecollect_service->createTransaction($payment);

        $this->assertArrayHasKey('ReturnCode', $payment->service_data);
        $this->assertSame('SUCCESS', $payment->service_data['ReturnCode']);
        $this->assertArrayHasKey('TicketId', $payment->service_data);
    }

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
}
