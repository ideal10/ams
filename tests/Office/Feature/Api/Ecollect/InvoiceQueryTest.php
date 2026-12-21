<?php

namespace Tests\Office\Feature\Api\Ecollect;

use App\Models\ElectronicPaymentSetting;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

class InvoiceQueryTest extends TenantTestCase
{
    private function makeInvoice(string $identificationNumber, int $consecutive, bool $paid = false): Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => $identificationNumber])
            ->create();

        return Invoice::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => 50000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
            'paid_at' => $paid ? now() : null,
        ]);
    }

    public function test_query_by_reference2_returns_matching_invoice(): void
    {
        $this->makeInvoice('900123456', 1001);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '1001', 'ServiceCode' => '01']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);
        $this->assertSame(['900123456', '1001'], $data['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('00', $data['RecordsArray'][0]['ItemArray'][0]['ItemCode']);
    }

    public function test_the_office_url_and_the_pre_rename_url_both_answer_queries(): void
    {
        $this->makeInvoice('900123456', 1001);
        $payload = ['ReferenceArray' => [['Reference2' => '1001', 'ServiceCode' => '01']]];

        $this->postJson(url('/office/api/v1/ecollect/invoices/query'), $payload)
            ->assertOk()
            ->assertJsonPath('ReturnCode', 'SUCCESS');
        $this->postJson(url('/private/api/v1/ecollect/invoices/query'), $payload)
            ->assertOk()
            ->assertJsonPath('ReturnCode', 'SUCCESS');
    }

    public function test_other_pre_rename_office_urls_only_redirect_page_visits(): void
    {
        $this->get(url('/private/login'))->assertRedirect(url('/office/login'));
        $this->postJson(url('/private/api/v1/electronic-payments/wompi/01ARZ3NDEKTSV4RRFFQ69G5FAV/webhook'))->assertMethodNotAllowed();
    }

    public function test_query_by_reference1_returns_owner_invoices(): void
    {
        $this->makeInvoice('900123456', 1002);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900123456', 'ServiceCode' => '01']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);
    }

    public function test_query_excludes_paid_invoices(): void
    {
        $this->makeInvoice('900123456', 1003, paid: true);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '1003', 'ServiceCode' => '01']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('NO_RECORDS', $data['ReturnCode']);
        $this->assertSame([], $data['RecordsArray']);
    }

    public function test_query_with_no_match_returns_no_records(): void
    {
        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => 'does-not-exist', 'ServiceCode' => '01']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('NO_RECORDS', $data['ReturnCode']);
        $this->assertSame([], $data['RecordsArray']);
    }

    public function test_a_manual_reference2_without_a_service_code_is_a_hard_error(): void
    {
        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '1001']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(500, $response->getStatusCode());
    }

    public function test_a_reference1_only_query_without_a_service_code_is_a_hard_error(): void
    {
        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900123456']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(500, $response->getStatusCode());
    }

    public function test_query_requires_reference_array(): void
    {
        $this->expectException(ValidationException::class);

        $request = Request::create('/', 'POST', []);

        app(InvoiceQueryController::class)->store($request);
    }

    private function configureEcollect(?string $icaServiceCode = '2002'): void
    {
        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => array_filter([
                'test_mode' => true,
                'api_key' => 'TEST_KEY',
                'service_code' => '1001',
                'ica_service_code' => $icaServiceCode,
            ]),
        ]));
    }

    private function fakeIcaLiquidations(array $liquidations): void
    {
        Http::fake(['*/ica-pending-liquidations*' => Http::response(['liquidations' => $liquidations])]);
    }

    private function icaLiquidation(array $overrides = []): array
    {
        return [
            'id_industria' => 700001,
            'tercero' => '900555111',
            'fiscal_year' => '2025',
            'issued_at' => '2026-03-01',
            'installment' => 1,
            'installments' => 2,
            'amount' => 600000,
            'total' => 1200000,
            ...$overrides,
        ];
    }

    public function test_ica_service_code_returns_the_taxpayers_open_installments_from_financiero(): void
    {
        $this->configureEcollect();
        $this->fakeIcaLiquidations([$this->icaLiquidation()]);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'ServiceCode' => '2002']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);

        $record = $data['RecordsArray'][0];
        $this->assertSame(['900555111', '700001', '1'], $record['ReferenceArray']);
        $this->assertSame('2002', $record['ServiceCode']);
        $this->assertSame('00', $record['ItemArray'][0]['ItemCode']);
        $this->assertSame('600000', $record['ItemArray'][0]['ItemValue']);
        $this->assertSame(['600000'], $record['ValueDateArray']);
        $this->assertCount(1, $record['MaxDateArray']);
        Http::assertSent(fn ($request) => $request['tercero'] === '900555111');
    }

    public function test_ica_query_by_liquidation_number_passes_it_to_financiero(): void
    {
        $this->configureEcollect();
        $this->fakeIcaLiquidations([$this->icaLiquidation()]);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '700001', 'ServiceCode' => '2002']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        Http::assertSent(fn ($request) => (string) $request['id_industria'] === '700001');
    }

    public function test_ica_query_with_a_non_numeric_liquidation_number_finds_nothing_without_calling_financiero(): void
    {
        $this->configureEcollect();
        Http::fake();

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => 'abc', 'ServiceCode' => '2002']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('NO_RECORDS', $data['ReturnCode']);
        Http::assertNothingSent();
    }

    public function test_ica_query_narrows_to_the_requested_installment(): void
    {
        $this->configureEcollect();
        $this->fakeIcaLiquidations([$this->icaLiquidation(['installment' => 2])]);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'Reference3' => '1', 'ServiceCode' => '2002']],
        ]);

        $this->assertSame('NO_RECORDS', app(InvoiceQueryController::class)->store($request)->getData(true)['ReturnCode']);
    }

    public function test_ica_uses_ecollects_default_service_code_when_there_is_no_override(): void
    {
        $this->configureEcollect(icaServiceCode: null);
        $this->fakeIcaLiquidations([$this->icaLiquidation()]);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'ServiceCode' => '02']],
        ]);

        $record = app(InvoiceQueryController::class)->store($request)->getData(true)['RecordsArray'][0];

        $this->assertSame('02', $record['ServiceCode']);
        $this->assertSame(['900555111', '700001', '1'], $record['ReferenceArray']);
    }

    public function test_a_service_code_that_is_not_the_ica_one_looks_up_property_tax(): void
    {
        $this->configureEcollect(icaServiceCode: null);
        $this->makeInvoice('900555111', 1010);
        Http::fake();

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'ServiceCode' => '2002']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame(['900555111', '1010'], $data['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('01', $data['RecordsArray'][0]['ServiceCode']);
        Http::assertNothingSent();
    }

    public function test_property_tax_records_carry_the_overridden_service_code(): void
    {
        $this->configureEcollect();
        tenancy()->central(fn () => ElectronicPaymentSetting::query()->update(['settings' => json_encode([
            'test_mode' => true, 'api_key' => 'TEST_KEY', 'service_code' => '1001', 'property_tax_service_code' => '11',
        ])]));
        $this->makeInvoice('900555111', 1012);

        $request = Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '1012', 'ServiceCode' => '11']]]);

        $this->assertSame('11', app(InvoiceQueryController::class)->store($request)->getData(true)['RecordsArray'][0]['ServiceCode']);
    }

    public function test_an_unreachable_financiero_answers_fail_system_for_ica(): void
    {
        $this->configureEcollect();
        Http::fake(['*/ica-pending-liquidations*' => Http::response([], 503)]);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'ServiceCode' => '2002']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(500, $response->getStatusCode());
    }

    public function test_an_answered_query_is_logged_with_its_references(): void
    {
        $this->makeInvoice('900123456', 1020);

        Log::shouldReceive('info')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'query answered')
            && $context['references'] === [['Reference2' => '1020', 'ServiceCode' => '01']]
            && $context['return_code'] === 'SUCCESS'
            && $context['records'] === 1);

        app(InvoiceQueryController::class)->store(Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '1020', 'ServiceCode' => '01']]]));
    }

    public function test_a_failed_query_is_logged_as_an_error(): void
    {
        $this->configureEcollect();
        Http::fake(['*/ica-pending-liquidations*' => Http::response([], 503)]);

        Log::shouldReceive('error')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'query failed')
            && $context['references'][0]['Reference1'] === '900555111');

        app(InvoiceQueryController::class)->store(Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900555111', 'ServiceCode' => '2002']],
        ]));
    }

    public function test_reference2_as_the_8020_barcode_field_finds_the_property_tax_invoice(): void
    {
        $this->makeInvoice('900123456', 42);

        $request = Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '010000042111005001']]]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertSame(['900123456', '010000042111005001'], $data['RecordsArray'][0]['ReferenceArray']);
    }

    public function test_reference2_as_the_8020_barcode_field_with_the_ica_code_looks_up_the_liquidation(): void
    {
        $this->configureEcollect(icaServiceCode: null);
        $this->fakeIcaLiquidations([$this->icaLiquidation()]);

        $request = Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '020700001111005001']]]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertSame('02', $data['RecordsArray'][0]['ServiceCode']);
        $this->assertSame(['900555111', '020700001111005001', '1'], $data['RecordsArray'][0]['ReferenceArray']);
        Http::assertSent(fn ($request) => (string) $request['id_industria'] === '700001');
    }

    public function test_a_barcode_field_for_another_service_gets_no_records(): void
    {
        $this->configureEcollect(icaServiceCode: null);
        $this->makeInvoice('900123456', 42);
        Http::fake();

        $request = Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '090000042111005001']]]);

        $this->assertSame('NO_RECORDS', app(InvoiceQueryController::class)->store($request)->getData(true)['ReturnCode']);
        Http::assertNothingSent();
    }

    public function test_a_tenant_without_an_ecollect_setting_answers_with_the_default_service_codes(): void
    {
        $this->makeInvoice('900123456', 1067);
        $this->fakeIcaLiquidations([$this->icaLiquidation()]);

        $property = app(InvoiceQueryController::class)->store(Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '010001067111005001']],
        ]))->getData(true);
        $ica = app(InvoiceQueryController::class)->store(Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '020700001111005001']],
        ]))->getData(true);

        $this->assertSame('01', $property['RecordsArray'][0]['ServiceCode']);
        $this->assertSame(['900123456', '010001067111005001'], $property['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('SUCCESS', $ica['ReturnCode']);
        $this->assertSame('02', $ica['RecordsArray'][0]['ServiceCode']);
    }

    public function test_query_by_reference2_returns_a_matching_authorized_invoice(): void
    {
        $this->makeAuthorizedInvoice('900123456', 1003);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => '1003', 'ServiceCode' => '01']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);
        $this->assertSame(['900123456', '1003'], $data['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('Factura Nro. 1003', $data['RecordsArray'][0]['ItemArray'][0]['ItemDesc']);
    }

    public function test_query_by_reference1_returns_the_owners_regular_and_authorized_invoices(): void
    {
        $this->makeInvoice('900123456', 1004);
        $this->makeAuthorizedInvoice('900123456', 1005);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900123456', 'ServiceCode' => '01']],
        ]);

        $data = app(InvoiceQueryController::class)->store($request)->getData(true);

        $this->assertCount(2, $data['RecordsArray']);
    }

    private function makeAuthorizedInvoice(string $identificationNumber, int $consecutive): AuthorizedInvoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => $identificationNumber])
            ->create();

        return AuthorizedInvoice::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => 50000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }
}
