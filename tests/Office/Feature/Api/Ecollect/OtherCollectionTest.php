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
 * eCollect ERP Agent service code `03`: Financiero other collections
 * (`otros recaudos`), which AMS reads from Financiero and records only as
 * electronic payments.
 */
class OtherCollectionTest extends TenantTestCase
{
    /** The `8020` field of Financiero's otros recaudos invoice for collection 17. */
    private const BARCODE_FIELD = '030000017000000000';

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
    private function collection(array $overrides = []): array
    {
        return [
            'id_recaudo' => 17,
            'tercero' => '900555111',
            'date' => '2026-11-10',
            'year' => 2026,
            'concept' => 'Alquiler de escenario',
            'total' => 350000,
            ...$overrides,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $collections
     */
    private function fakeFinanciero(array $collections): void
    {
        Http::fake([
            '*/other-collections-pending*' => Http::response(['collections' => $collections]),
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
    private function notify(string $ticketId, int|string $transValue = 350000, ?array $documents = null): array
    {
        $request = Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-03',
            'TransValue' => $transValue,
            'BankProcessDate' => '2026-11-17',
            'DocumentsArray' => $documents ?? [
                ['ServiceCode' => '03', 'ReferenceArray' => ['900555111', self::BARCODE_FIELD]],
            ],
        ]);

        return app(PaymentNotificationController::class)->store($request)->getData(true);
    }

    public function test_the_other_collection_invoice_barcode_is_answered_with_the_collection_pending_in_financiero(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $this->fakeFinanciero([$this->collection()]);

        $data = $this->queryGateway(['Reference2' => self::BARCODE_FIELD]);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);

        $record = $data['RecordsArray'][0];
        $this->assertSame('03', $record['ServiceCode']);
        $this->assertSame(['900555111', self::BARCODE_FIELD], $record['ReferenceArray']);
        $this->assertSame('Otros recaudos 17: Alquiler de escenario', $record['ItemArray'][0]['ItemDesc']);
        $this->assertSame('350000', $record['ItemArray'][0]['ItemValue']);
        $this->assertSame(['350000'], $record['ValueDateArray']);
        $this->assertSame(['2026-12-31T23:59:59'], $record['MaxDateArray']);
        Http::assertSent(fn ($request) => (string) $request['id_recaudo'] === '17');
    }

    public function test_on_the_last_evening_of_the_year_the_limit_is_still_this_year(): void
    {
        // 23:30 in Bogotá on December 31st, already next year in UTC.
        $this->travelTo('2027-01-01 04:30:00');
        $this->fakeFinanciero([$this->collection()]);

        $data = $this->queryGateway(['Reference2' => self::BARCODE_FIELD]);

        $this->assertSame(['2026-12-31T23:59:59'], $data['RecordsArray'][0]['MaxDateArray']);
    }

    public function test_a_lookup_by_taxpayer_returns_each_pending_collection_with_its_number_as_reference2(): void
    {
        $this->fakeFinanciero([$this->collection(), $this->collection(['id_recaudo' => 18])]);

        $data = $this->queryGateway(['Reference1' => '900555111', 'ServiceCode' => '03']);

        $this->assertSame(
            [['900555111', '17'], ['900555111', '18']],
            array_column($data['RecordsArray'], 'ReferenceArray'),
        );
        Http::assertSent(fn ($request) => $request['tercero'] === '900555111');
    }

    public function test_nothing_pending_in_financiero_answers_no_records(): void
    {
        $this->fakeFinanciero([]);

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
    }

    public function test_a_non_numeric_collection_number_finds_nothing_without_calling_financiero(): void
    {
        Http::fake();

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => 'abc', 'ServiceCode' => '03'])['ReturnCode']);
        Http::assertNothingSent();
    }

    public function test_an_unreachable_financiero_answers_fail_system(): void
    {
        Http::fake(['*/other-collections-pending*' => Http::response([], 503)]);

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
            'settings' => ['test_mode' => true, 'api_key' => 'TEST_KEY', 'service_code' => '1001', 'other_collections_service_code' => '13'],
        ]));
        $this->fakeFinanciero([$this->collection()]);

        $data = $this->queryGateway(['Reference2' => '130000017000000000']);

        $this->assertSame('13', $data['RecordsArray'][0]['ServiceCode']);
        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
    }

    public function test_a_notification_is_recorded_only_as_an_electronic_payment(): void
    {
        $this->fakeFinanciero([$this->collection()]);

        $this->assertSame('SUCCESS', $this->notify('TICKET-03-001')['ReturnCode']);

        $payment = ElectronicPayment::sole();
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->status);
        $this->assertSame('ecollect', $payment->provider);
        $this->assertSame('TICKET-03-001', $payment->service_transaction_id);
        $this->assertSame('financiero-other-collection:17', $payment->external_reference);
        $this->assertNull($payment->payable_type);
        $this->assertNull($payment->payable_id);
        $this->assertNotNull($payment->processed_at);
        $this->assertSame('350000.00', $payment->getRawOriginal('amount'));

        $collection = collect($payment->service_data)->firstWhere('action', 'financiero_other_collection')['data'];
        $this->assertSame(17, $collection['id_recaudo']);
        $this->assertSame('900555111', $collection['tercero']);
        $this->assertSame('Alquiler de escenario', $collection['concept']);

        $posting = FinancieroPosting::sole();
        $this->assertSame(FinancieroPostingStatus::MANUAL_REQUIRED, $posting->status);
        $this->assertSame('financiero-other-collection:17', $posting->financiero_reference['external_reference']);
        $this->assertTrue($posting->postable_id === $payment->id);

        Queue::assertNothingPushed();
        Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'other-collections-pending'));
    }

    public function test_a_retry_of_the_recorded_ticket_is_acknowledged_without_a_second_row(): void
    {
        $this->fakeFinanciero([$this->collection()]);

        $this->notify('TICKET-03-002');

        $this->assertSame('SUCCESS', $this->notify('TICKET-03-002')['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());
    }

    public function test_a_wrong_amount_is_rejected(): void
    {
        $this->fakeFinanciero([$this->collection()]);

        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-03-003', transValue: 100000)['ReturnCode']);
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::sole()->status);
        $this->assertNull(ElectronicPayment::sole()->external_reference);
    }

    public function test_a_collection_financiero_no_longer_has_pending_is_rejected(): void
    {
        $this->fakeFinanciero([]);

        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-03-004')['ReturnCode']);
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::sole()->status);
    }

    public function test_a_collection_already_paid_online_is_neither_offered_nor_accepted_again(): void
    {
        $this->fakeFinanciero([$this->collection()]);
        $this->notify('TICKET-03-005');

        $this->assertSame('NO_RECORDS', $this->queryGateway(['Reference2' => self::BARCODE_FIELD])['ReturnCode']);
        $this->assertSame('FAIL_SYSTEM', $this->notify('TICKET-03-006')['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::where('status', TransactionStatus::SUCCEEDED)->count());
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::where('service_transaction_id', 'TICKET-03-006')->sole()->status);
    }

    public function test_a_collection_cannot_share_a_ticket_with_other_documents(): void
    {
        $this->fakeFinanciero([$this->collection()]);
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => '900555111'])
            ->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 2030,
            'amount' => 50000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $data = $this->notify('TICKET-03-007', transValue: 400000, documents: [
            ['ServiceCode' => '01', 'ReferenceArray' => ['900555111', '2030']],
            ['ServiceCode' => '03', 'ReferenceArray' => ['900555111', self::BARCODE_FIELD]],
        ]);

        $this->assertSame('FAIL_SYSTEM', $data['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, ElectronicPayment::where('status', TransactionStatus::SUCCEEDED)->count());
    }
}
