<?php

namespace Tests\Office\Feature\Api\Ecollect;

use App\Enums\TenantFeature;
use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TenantTestCase;

class PaymentNotificationTest extends TenantTestCase
{
    private const ICA_SERVICE_CODE = '02';

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();
        // These ICA cases are Financiero liquidations; with `ica-tax` on, AMS slips are paid instead (IcaEcollectSlipTest).
        TenantFeature::IcaTax->deactivate($this->tenant);

        Queue::fake();

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => [
                'test_mode' => true,
                'api_key' => 'TEST_KEY',
                'service_code' => '1001',
            ],
        ]));
    }

    private function succeededPayments(): int
    {
        return ElectronicPayment::where('status', TransactionStatus::SUCCEEDED)->count();
    }

    private function makeInvoice(string $identificationNumber, int $consecutive): Invoice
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
        ]);
    }

    /**
     * A financiero stub for the ICA lookup; anything else that goes out is swallowed.
     *
     * @param  array<int, array<string, mixed>>  $icaLiquidations
     */
    private function fakeFinanciero(array $icaLiquidations = []): void
    {
        Http::fake([
            '*/ica-pending-liquidations*' => Http::response(['liquidations' => $icaLiquidations]),
            '*' => Http::response([]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function notifyRequest(string $ticketId, string $reference1, string $reference2, int|string $transValue = 50000, array $overrides = [], ?string $serviceCode = null): Request
    {
        return Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-001',
            'TransValue' => $transValue,
            'BankProcessDate' => now()->toDateString(),
            'DocumentsArray' => [
                $serviceCode === null
                    ? ['ReferenceArray' => [$reference1, $reference2]]
                    : ['ServiceCode' => $serviceCode, 'ReferenceArray' => [$reference1, $reference2]],
            ],
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function icaLiquidation(int $installment = 1, int $installments = 1, int $amount = 1000000): array
    {
        return [
            'id_industria' => 700001,
            'tercero' => '900555111',
            'fiscal_year' => '2025',
            'issued_at' => '2026-03-01',
            'installment' => $installment,
            'installments' => $installments,
            'amount' => $amount,
            'total' => $amount * $installments,
            'components' => [],
        ];
    }

    private function notifyIca(string $ticketId, int $transValue = 1000000, string $installment = '1'): Request
    {
        return $this->notifyRequest($ticketId, '900555111', '700001', $transValue, [
            'DocumentsArray' => [
                ['ServiceCode' => self::ICA_SERVICE_CODE, 'ReferenceArray' => ['900555111', '700001', $installment]],
            ],
        ]);
    }

    public function test_notification_marks_invoice_paid(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2001);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-001', '900123456', '2001', serviceCode: '01'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-AGENT-001',
        ]);
    }

    public function test_duplicate_ticket_id_short_circuits_without_reprocessing(): void
    {
        $this->fakeFinanciero();
        $this->makeInvoice('900123456', 2002);

        $controller = app(PaymentNotificationController::class);
        $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002', serviceCode: '01'));

        $this->assertSame(1, $this->succeededPayments());

        Http::fake(['*' => Http::response([], 500)]);

        $response = $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002', serviceCode: '01'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());
        Http::assertNothingSent();
    }

    public function test_unmatched_reference_returns_fail_system(): void
    {
        $this->fakeFinanciero();

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-003', '900000000', 'does-not-exist'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_missing_ticket_id_is_validation_error(): void
    {
        $this->expectException(ValidationException::class);

        $request = Request::create('/', 'POST', []);

        app(PaymentNotificationController::class)->store($request);
    }

    public function test_amount_different_from_the_invoice_total_is_rejected_and_logged(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2004);

        Log::shouldReceive('error')->once()->withArgs(fn (string $message) => str_contains($message, 'does not match'));

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-004', '900123456', '2004', transValue: 1000, serviceCode: '01'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_amount_with_trailing_zero_decimals_matches(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2005);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-005', '900123456', '2005', transValue: '50000.00', serviceCode: '01'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_one_ticket_can_settle_several_invoices_when_the_amount_is_their_sum(): void
    {
        $this->fakeFinanciero();
        $first = $this->makeInvoice('900123456', 2006);
        $second = $this->makeInvoice('900123457', 2007);

        $request = $this->notifyRequest('TICKET-AGENT-006', '', '', 100000, [
            'DocumentsArray' => [
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123456', '2006']],
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123457', '2007']],
            ],
        ]);

        $response = app(PaymentNotificationController::class)->store($request);

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($first->fresh()->paid_at);
        $this->assertNotNull($second->fresh()->paid_at);
        $this->assertSame(2, ElectronicPayment::where('service_transaction_id', 'TICKET-AGENT-006')->count());
    }

    public function test_a_ticket_of_several_older_invoices_with_cents_pays_what_each_was_quoted(): void
    {
        $this->fakeFinanciero();
        $invoices = [$this->makeInvoice('900123456', 2016), $this->makeInvoice('900123457', 2017)];

        foreach ($invoices as $invoice) {
            $invoice->forceFill(['amount' => '50000.50'])->save();
        }

        // Quoted as 50001 each; both together rounded once would be 100001.
        $request = $this->notifyRequest('TICKET-AGENT-016', '', '', 100002, [
            'DocumentsArray' => [
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123456', '2016']],
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123457', '2017']],
            ],
        ]);

        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);

        foreach ($invoices as $invoice) {
            $this->assertNotNull($invoice->fresh()->paid_at);
        }
    }

    public function test_one_ticket_cannot_be_recorded_twice_for_the_same_invoice(): void
    {
        $invoice = $this->makeInvoice('900123456', 2008);

        foreach ([1, 2] as $attempt) {
            $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
            $payment->save();

            if ($attempt === 2) {
                $this->expectException(UniqueConstraintViolationException::class);
            }

            $payment->setServiceTransactionId('TICKET-AGENT-008');
        }
    }

    public function test_a_non_ok_tran_state_is_not_treated_as_paid(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2015);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-015', '900123456', '2015', overrides: ['TranState' => 'NOT_AUTHORIZED']));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
        Http::assertNothingSent();
    }

    public function test_a_tenant_without_an_ecollect_setting_still_pays_by_the_default_service_codes(): void
    {
        tenancy()->central(fn () => ElectronicPaymentSetting::query()->delete());
        $this->fakeFinanciero([$this->icaLiquidation()]);
        $invoice = $this->makeInvoice('900123456', 2018);

        $property = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-018', '900123456', '010002018111005001'));

        $this->assertSame('SUCCESS', $property->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);

        $ica = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-ICA-018', '900555111', '020700001111005001', 1000000));

        $this->assertSame('SUCCESS', $ica->getData(true)['ReturnCode']);
        $this->assertSame(1, IcaPayment::count());
    }

    public function test_a_ledger_failure_never_rejects_a_property_tax_notification(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2050);
        $broken = true;
        Transaction::creating(function () use (&$broken): void {
            if ($broken) {
                throw new RuntimeException('ledger down');
            }
        });

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-050', '900123456', '2050', serviceCode: '01'));

        $this->assertLedgerFailureKeptThePayment($response, 'TICKET-AGENT-050');
        $this->assertNotNull($invoice->fresh()->paid_at);

        $broken = false;
        $this->assertRepairRecordsThePayment();
    }

    public function test_a_ledger_failure_never_rejects_an_ica_notification(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);
        $broken = true;
        Transaction::creating(function () use (&$broken): void {
            if ($broken) {
                throw new RuntimeException('ledger down');
            }
        });

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-050'));

        $this->assertLedgerFailureKeptThePayment($response, 'TICKET-ICA-050');
        $this->assertNotNull(IcaPayment::sole()->paid_at);

        $broken = false;
        $this->assertRepairRecordsThePayment();
    }

    private function assertLedgerFailureKeptThePayment(JsonResponse $response, string $ticketId): void
    {
        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(TransactionStatus::SUCCEEDED, ElectronicPayment::where('service_transaction_id', $ticketId)->sole()->status);
        $this->assertSame(0, Transaction::count());

        $event = LedgerEvent::sole();
        $this->assertNull($event->recorded_at);
        $this->assertSame('ledger down', $event->last_error);

        // The voucher goes out regardless, with no ledger transaction yet.
        $posting = FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole();
        $this->assertNull($posting->transaction_id);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($posting));
    }

    private function assertRepairRecordsThePayment(): void
    {
        $this->artisan('treasury:repair-ledger', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $payment = Transaction::where('kind', TransactionKind::PAYMENT)->sole();
        $this->assertSame($payment->id, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->transaction_id);
        $this->assertNotNull(LedgerEvent::sole()->recorded_at);
    }

    public function test_notification_pays_an_ica_installment_and_queues_the_financiero_voucher(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-001'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);

        $ica = IcaPayment::firstOrFail();
        $this->assertSame(700001, $ica->financiero_liquidation_id);
        $this->assertSame('900555111', $ica->taxpayer_identification);
        $this->assertNotNull($ica->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-ICA-001',
            'payable_type' => (new IcaPayment)->getMorphClass(),
            'payable_id' => $ica->id,
            'status' => TransactionStatus::SUCCEEDED->value,
        ]);
        Queue::assertPushed(ProcessFinancieroPosting::class);
    }

    public function test_ica_notification_with_the_wrong_amount_is_rejected(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-002', transValue: 400000));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_ica_installment_that_financiero_no_longer_offers_is_rejected(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation(installment: 2, installments: 2, amount: 600000)]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-003', transValue: 600000, installment: '1'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
    }

    public function test_a_second_ticket_for_an_already_recorded_ica_installment_is_not_acknowledged(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $controller = app(PaymentNotificationController::class);
        $controller->store($this->notifyIca('TICKET-ICA-004'));

        $response = $controller->store($this->notifyIca('TICKET-ICA-005'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, IcaPayment::count());
        $this->assertSame(1, $this->succeededPayments());
        $this->assertSame(TransactionStatus::ERROR, ElectronicPayment::where('service_transaction_id', 'TICKET-ICA-005')->firstOrFail()->status);
    }

    public function test_the_ica_service_code_can_be_overridden_in_the_setting(): void
    {
        tenancy()->central(fn () => ElectronicPaymentSetting::sole()->update(['settings' => [
            'test_mode' => true, 'api_key' => 'TEST_KEY', 'service_code' => '1001', 'ica_service_code' => '2002',
        ]]));
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $request = $this->notifyRequest('TICKET-ICA-006', '900555111', '700001', 1000000, [
            'DocumentsArray' => [['ServiceCode' => '2002', 'ReferenceArray' => ['900555111', '700001', '1']]],
        ]);

        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);
        $this->assertSame(1, IcaPayment::count());
    }

    public function test_a_service_code_that_is_not_the_ica_one_is_resolved_as_a_property_tax_invoice(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $request = $this->notifyRequest('TICKET-ICA-007', '900555111', '700001', 1000000, [
            'DocumentsArray' => [['ServiceCode' => '01', 'ReferenceArray' => ['900555111', '700001', '1']]],
        ]);

        $this->assertSame('FAIL_SYSTEM', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
    }

    public function test_a_rejected_notification_is_kept_as_an_electronic_payment_for_audit(): void
    {
        $this->fakeFinanciero();

        app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-030', '900123456', '2030', overrides: ['SessionToken' => 'secret']));

        $payment = ElectronicPayment::firstOrFail();

        $this->assertSame(TransactionStatus::ERROR, $payment->status);
        $this->assertSame('ecollect', $payment->provider);
        $this->assertSame('TICKET-AGENT-030', $payment->service_transaction_id);
        $this->assertNull($payment->payable_id);
        $this->assertNotNull($payment->processed_at);

        $notification = collect($payment->service_data)->firstWhere('action', 'ecollect_agent_notification')['data'];
        $this->assertSame(['900123456', '2030'], $notification['DocumentsArray'][0]['ReferenceArray']);
        $this->assertArrayNotHasKey('SessionToken', $notification);
        $this->assertNotEmpty(collect($payment->service_data)->firstWhere('action', 'ecollect_agent_rejection')['data']['reason']);
    }

    public function test_a_declined_tran_state_is_kept_as_declined(): void
    {
        $this->fakeFinanciero();

        app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-031', '900123456', '2031', overrides: ['TranState' => 'NOT_AUTHORIZED']));

        $this->assertSame(TransactionStatus::DECLINED, ElectronicPayment::firstOrFail()->status);
    }

    public function test_retries_of_a_rejected_ticket_reuse_one_row_and_the_accepted_retry_becomes_the_payment(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2032);
        $controller = app(PaymentNotificationController::class);

        $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032', overrides: ['TranState' => 'PENDING'], serviceCode: '01'));
        $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032', overrides: ['TranState' => 'PENDING'], serviceCode: '01'));

        $this->assertSame(1, ElectronicPayment::count());
        $this->assertCount(2, collect(ElectronicPayment::first()->service_data)->where('action', 'ecollect_agent_notification'));

        $response = $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032', serviceCode: '01'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());

        $payment = ElectronicPayment::firstOrFail();
        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->status);
        $this->assertSame($invoice->id, $payment->payable_id);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertNotEmpty(collect($payment->service_data)->where('action', 'ecollect_agent_rejection'));
    }

    public function test_a_multi_document_ticket_reuses_the_attempt_for_the_first_document_only(): void
    {
        $this->fakeFinanciero();
        $this->makeInvoice('900123456', 2033);
        $this->makeInvoice('900123457', 2034);

        app(PaymentNotificationController::class)->store($this->notifyRequest('TICKET-AGENT-033', '', '', 100000, [
            'DocumentsArray' => [
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123456', '2033']],
                ['ServiceCode' => '01', 'ReferenceArray' => ['900123457', '2034']],
            ],
        ]));

        $payments = ElectronicPayment::where('service_transaction_id', 'TICKET-AGENT-033')->get();

        $this->assertCount(2, $payments);
        $this->assertSame(2, $payments->where('status', TransactionStatus::SUCCEEDED)->count());
        $this->assertSame(2, $payments->whereNotNull('payable_id')->count());
        $this->assertSame([50000, 50000], $payments->map(fn ($payment) => (int) MoneyFactory::toWholeUnitDecimalString($payment->amount))->all());
    }

    public function test_session_token_is_optional_and_stripped_from_the_audit_trail(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2041);

        $request = Request::create('/', 'POST', [
            'TicketId' => 'TICKET-AGENT-041',
            'TransValue' => 50000,
            'SessionToken' => 'secret',
            'DocumentsArray' => [['ServiceCode' => '01', 'ReferenceArray' => ['900123456', '2041']]],
        ]);

        $response = app(PaymentNotificationController::class)->store($request);

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(0, IcaPayment::count());

        $notification = collect(ElectronicPayment::firstOrFail()->service_data)->firstWhere('action', 'ecollect_agent_notification')['data'];
        $this->assertArrayNotHasKey('SessionToken', $notification);
    }

    public function test_a_manual_reference2_without_a_service_code_is_rejected(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 2042);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-042', '900123456', '2042'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_the_8020_barcode_field_in_reference2_pays_the_property_tax_invoice(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 42);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-050', '900123456', '010000042111005001'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_the_8020_barcode_field_with_the_ica_code_pays_the_ica_installment(): void
    {
        $this->fakeFinanciero([$this->icaLiquidation()]);

        $request = $this->notifyRequest('TICKET-ICA-050', '900555111', '020700001111005001', 1000000);

        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);
        $this->assertSame(700001, IcaPayment::firstOrFail()->financiero_liquidation_id);
    }

    public function test_a_barcode_field_for_another_service_is_rejected(): void
    {
        $this->fakeFinanciero();
        $invoice = $this->makeInvoice('900123456', 42);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-051', '900123456', '090000042111005001'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_notification_marks_an_authorized_invoice_paid_and_syncs_its_liquidation(): void
    {
        $this->fakeFinanciero();
        Queue::fake();
        $authorized = $this->makeAuthorizedInvoice('900123456', 2002);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-AUTH', '900123456', '2002', serviceCode: '01'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($authorized->fresh()->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-AGENT-AUTH',
            'payable_id' => $authorized->id,
        ]);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->idempotency_key === 'invoice:2002:sync:1');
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
