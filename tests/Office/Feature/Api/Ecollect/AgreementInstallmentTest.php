<?php

namespace Tests\Office\Feature\Api\Ecollect;

use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

/**
 * eCollect ERP Agent service code `04`: Financiero property tax agreement
 * installments, which AMS reads from Financiero and records only as
 * electronic payments.
 */
class AgreementInstallmentTest extends TenantTestCase
{
    /** The `8020` field of Financiero's installment invoice for agreement 52. */
    private const BARCODE_FIELD = '040000052111005057';

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        Queue::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function installment(array $overrides = []): array
    {
        return [
            'idacuerdo' => 52,
            'tercero' => '900555111',
            'codcatastral' => '000300030018000',
            'installment' => 3,
            'installments' => 9,
            'amount' => 1205369,
            'due_date' => '2026-12-13',
            'agreement_total' => 10848321,
            'paid_to_date' => 2410738,
            ...$overrides,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $installments
     */
    private function fakeFinanciero(array $installments): void
    {
        Http::fake([
            '*/property-tax-agreement-installments*' => Http::response(['installments' => $installments]),
            '*' => Http::response([]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $reference
     * @return array<string, mixed>
     */
    private function queryGateway(array $reference): array
    {
        return app(InvoiceQueryController::class)
            ->store(Request::create('/', 'POST', ['ReferenceArray' => [$reference]]))
            ->getData(true);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $documents
     */
    private function notify(string $ticketId, int|string $transValue = 1205369, ?array $documents = null): array
    {
        $request = Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-04',
            'TransValue' => $transValue,
            'BankProcessDate' => '2026-11-17',
            'DocumentsArray' => $documents ?? [
                ['ServiceCode' => '04', 'ReferenceArray' => ['900555111', self::BARCODE_FIELD, '3']],
            ],
        ]);

        return app(PaymentNotificationController::class)->store($request)->getData(true);
    }

    public function test_the_installment_invoice_barcode_is_answered_with_the_installment_due_in_financiero(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $this->fakeFinanciero([$this->installment()]);

        $data = $this->queryGateway(['Reference2' => self::BARCODE_FIELD]);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);

        $record = $data['RecordsArray'][0];
        $this->assertSame('04', $record['ServiceCode']);
        $this->assertSame(['900555111', self::BARCODE_FIELD, '3'], $record['ReferenceArray']);
        $this->assertSame('Acuerdo de pago 52 cuota 3 de 9', $record['ItemArray'][0]['ItemDesc']);
        $this->assertSame('1205369', $record['ItemArray'][0]['ItemValue']);
        $this->assertSame(['1205369'], $record['ValueDateArray']);
        $this->assertSame(['2026-12-13T23:59:59'], $record['MaxDateArray']);
        Http::assertSent(fn ($request) => (string) $request['idacuerdo'] === '52');
    }

    public function test_a_lookup_by_taxpayer_returns_each_open_agreement_with_the_agreement_number_as_reference2(): void
    {
        $this->fakeFinanciero([$this->installment(), $this->installment(['idacuerdo' => 60, 'installment' => 1])]);

        $data = $this->queryGateway(['Reference1' => '900555111', 'ServiceCode' => '04']);

        $this->assertSame(
            [['900555111', '52', '3'], ['900555111', '60', '1']],
            array_column($data['RecordsArray'], 'ReferenceArray'),
        );
        Http::assertSent(fn ($request) => $request['tercero'] === '900555111');
    }

    public function test_an_installment_due_today_is_payable_until_bogotas_midnight(): void
    {
        // 23:30 in Bogotá on December 13th, already the 14th in UTC.
        $this->travelTo('2026-12-14 04:30:00');
        $this->fakeFinanciero([$this->installment()]);

        $data = $this->queryGateway(['Reference2' => self::BARCODE_FIELD]);

        $this->assertSame(['2026-12-13T23:59:59'], $data['RecordsArray'][0]['MaxDateArray']);
    }

    public function test_a_past_or_missing_due_date_is_payable_until_the_end_of_the_year(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $this->fakeFinanciero([$this->installment(['due_date' => '2018-12-18']), $this->installment(['idacuerdo' => 60, 'due_date' => '--'])]);

        $data = $this->queryGateway(['Reference1' => '900555111', 'ServiceCode' => '04']);

        $this->assertSame(
            [['2026-12-31T23:59:59'], ['2026-12-31T23:59:59']],
            array_column($data['RecordsArray'], 'MaxDateArray'),
        );
    }

    public function test_nothing_due_in_financiero_answers_no_records(): void
    {
        $this->fakeFinanciero([]);

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
    }

    public function test_a_non_numeric_agreement_number_finds_nothing_without_calling_financiero(): void
    {
        Http::fake();

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => 'abc', 'ServiceCode' => '04'])['ReturnCode']);
        Http::assertNothingSent();
    }

    public function test_an_unreachable_financiero_answers_fail_system(): void
    {
        Http::fake(['*/property-tax-agreement-installments*' => Http::response([], 503)]);

        $response = app(InvoiceQueryController::class)
            ->store(Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => self::BARCODE_FIELD]]]));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(500, $response->getStatusCode());
    }

    public function test_the_service_code_can_be_overridden_in_the_setting(): void
    {
        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => ['test_mode' => true, 'api_key' => 'TEST_KEY', 'service_code' => '1001', 'agreement_installment_service_code' => '14'],
        ]));
        $this->fakeFinanciero([$this->installment()]);

        $data = $this->queryGateway(['Reference2' => '140000052111005057']);

        $this->assertSame('14', $data['RecordsArray'][0]['ServiceCode']);
        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
    }

    public function test_a_notification_is_recorded_only_as_an_electronic_payment(): void
    {
        $this->fakeFinanciero([$this->installment()]);

        $this->assertSame('SUCCESS', $this->notify('TICKET-04-001')['ReturnCode']);

        $payment = ElectronicPayment::sole();
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->status);
        $this->assertSame('ecollect', $payment->provider);
        $this->assertSame('TICKET-04-001', $payment->service_transaction_id);
        $this->assertSame('financiero-agreement:52:installment:3', $payment->external_reference);
        $this->assertNull($payment->payable_type);
        $this->assertNull($payment->payable_id);
        $this->assertNotNull($payment->processed_at);
        $this->assertSame('1205369.00', $payment->getRawOriginal('amount'));

        $installment = collect($payment->service_data)->firstWhere('action', 'financiero_agreement_installment')['data'];
        $this->assertSame(52, $installment['idacuerdo']);
        $this->assertSame(3, $installment['installment']);
        $this->assertSame('000300030018000', $installment['codcatastral']);

        $posting = FinancieroPosting::sole();
        $this->assertSame(FinancieroPostingStatus::MANUAL_REQUIRED, $posting->status);
        $this->assertSame('financiero-agreement:52:installment:3', $posting->financiero_reference['external_reference']);
        $this->assertTrue($posting->postable_id === $payment->id);

        Queue::assertNothingPushed();
        Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'property-tax-agreement-installments'));
    }

    public function test_a_retry_of_the_recorded_ticket_is_acknowledged_without_a_second_row(): void
    {
        $this->fakeFinanciero([$this->installment()]);

        $this->notify('TICKET-04-002');

        $this->assertSame('SUCCESS', $this->notify('TICKET-04-002')['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());
    }

    public function test_a_wrong_amount_is_rejected(): void
    {
        $this->fakeFinanciero([$this->installment()]);

        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-04-003', transValue: 1000000)['ReturnCode']);
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::sole()->status);
        $this->assertNull(ElectronicPayment::sole()->external_reference);
    }

    public function test_an_installment_financiero_no_longer_has_due_is_rejected(): void
    {
        $this->fakeFinanciero([$this->installment(['installment' => 4])]);

        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-04-004')['ReturnCode']);
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::sole()->status);
    }

    public function test_an_installment_already_paid_online_is_neither_offered_nor_accepted_again(): void
    {
        $this->fakeFinanciero([$this->installment()]);
        $this->notify('TICKET-04-005');

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-04-006')['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::where('status', TransactionStatus::SUCCEEDED)->count());
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::where('service_transaction_id', 'TICKET-04-006')->sole()->status);
    }

    public function test_an_installment_cannot_share_a_ticket_with_other_documents(): void
    {
        $this->fakeFinanciero([$this->installment()]);
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => '900555111'])
            ->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 2040,
            'amount' => 50000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $data = $this->notify('TICKET-04-007', transValue: 1255369, documents: [
            ['ServiceCode' => '01', 'ReferenceArray' => ['900555111', '2040']],
            ['ServiceCode' => '04', 'ReferenceArray' => ['900555111', self::BARCODE_FIELD, '3']],
        ]);

        $this->assertSame('FAIL_SYSTEM', $data['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, ElectronicPayment::where('status', TransactionStatus::SUCCEEDED)->count());
    }
}
