<?php

namespace Tests\Private\Feature\Api\Ecollect;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Private\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\IcaPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Support\Money\MoneyFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

class PaymentNotificationTest extends TenantTestCase
{
    private const ENTITY_CODE = 'TEST_ENTITY';

    private const ICA_SERVICE_CODE = '02';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => [
                'test_mode' => true,
                'entity_code' => self::ENTITY_CODE,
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
     * What eCollect itself says about the ticket (getTransactionInformation),
     * plus a financiero stub for the ICA lookup.
     *
     * @param  array<int, array<string, mixed>>  $icaLiquidations
     */
    private function fakeEcollect(string $state = 'OK', int|string $value = 50000, string $trazability = 'TRZ-001', array $icaLiquidations = []): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/getTransactionInformation' => Http::response([
                'ReturnCode' => 'SUCCESS',
                'TranState' => $state,
                'TransValue' => $value,
                'TrazabilityCode' => $trazability,
            ]),
            '*/verifySessionToken' => Http::response(['ReturnCode' => 'SUCCESS']),
            '*/ica-pending-liquidations*' => Http::response(['liquidations' => $icaLiquidations]),
            '*' => Http::response([]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function notifyRequest(string $ticketId, string $reference1, string $reference2, int|string $transValue = 50000, array $overrides = []): Request
    {
        return Request::create('/', 'POST', [
            'EntityCode' => self::ENTITY_CODE,
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-001',
            'TransValue' => $transValue,
            'BankProcessDate' => now()->toDateString(),
            'DocumentsArray' => [
                ['ReferenceArray' => [$reference1, $reference2]],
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
        $this->fakeEcollect();
        $invoice = $this->makeInvoice('900123456', 2001);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-001', '900123456', '2001'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-AGENT-001',
        ]);
    }

    public function test_notification_keeps_the_ecollect_verification_with_the_payment(): void
    {
        $this->fakeEcollect();
        $this->makeInvoice('900123456', 2009);

        app(PaymentNotificationController::class)->store($this->notifyRequest('TICKET-AGENT-009', '900123456', '2009'));

        $actions = collect(ElectronicPayment::firstOrFail()->service_data)->pluck('action');

        $this->assertContains('ecollect_agent_notification', $actions);
        $this->assertContains('ecollect_agent_verification', $actions);
    }

    public function test_duplicate_ticket_id_short_circuits_without_reprocessing(): void
    {
        $this->fakeEcollect();
        $this->makeInvoice('900123456', 2002);

        $controller = app(PaymentNotificationController::class);
        $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002'));

        $this->assertSame(1, $this->succeededPayments());

        Http::fake(['*' => Http::response([], 500)]);

        $response = $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());
        Http::assertNothingSent();
    }

    public function test_unmatched_reference_returns_fail_system(): void
    {
        $this->fakeEcollect();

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
        $this->fakeEcollect(value: 1000);
        $invoice = $this->makeInvoice('900123456', 2004);

        Log::shouldReceive('error')->once()->withArgs(fn (string $message) => str_contains($message, 'does not match'));

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-004', '900123456', '2004', transValue: 1000));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_amount_with_trailing_zero_decimals_matches(): void
    {
        $this->fakeEcollect(value: '50000.00');
        $invoice = $this->makeInvoice('900123456', 2005);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-005', '900123456', '2005', transValue: '50000.00'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_one_ticket_can_settle_several_invoices_when_the_amount_is_their_sum(): void
    {
        $this->fakeEcollect(value: 100000);
        $first = $this->makeInvoice('900123456', 2006);
        $second = $this->makeInvoice('900123457', 2007);

        $request = $this->notifyRequest('TICKET-AGENT-006', '', '', 100000, [
            'DocumentsArray' => [
                ['ReferenceArray' => ['900123456', '2006']],
                ['ReferenceArray' => ['900123457', '2007']],
            ],
        ]);

        $response = app(PaymentNotificationController::class)->store($request);

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($first->fresh()->paid_at);
        $this->assertNotNull($second->fresh()->paid_at);
        $this->assertSame(2, ElectronicPayment::where('service_transaction_id', 'TICKET-AGENT-006')->count());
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

    public function test_a_ticket_ecollect_does_not_know_is_rejected_and_nothing_is_paid(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/getTransactionInformation' => Http::response(['ReturnCode' => 'FAIL_INVALIDTICKETID']),
        ]);
        $invoice = $this->makeInvoice('900123456', 2010);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('FORGED-TICKET', '900123456', '2010'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_a_ticket_ecollect_reports_as_not_paid_is_rejected(): void
    {
        $this->fakeEcollect(state: 'PENDING');
        $invoice = $this->makeInvoice('900123456', 2011);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-011', '900123456', '2011'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_a_value_different_from_what_ecollect_recorded_is_rejected(): void
    {
        $this->fakeEcollect(value: 10);
        $invoice = $this->makeInvoice('900123456', 2012);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-012', '900123456', '2012'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_a_trazability_code_different_from_ecollects_is_rejected(): void
    {
        $this->fakeEcollect(trazability: 'OTHER');
        $invoice = $this->makeInvoice('900123456', 2013);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-013', '900123456', '2013'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_unreachable_ecollect_fails_closed(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $invoice = $this->makeInvoice('900123456', 2014);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-014', '900123456', '2014'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_a_non_ok_tran_state_is_not_treated_as_paid(): void
    {
        $this->fakeEcollect();
        $invoice = $this->makeInvoice('900123456', 2015);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-015', '900123456', '2015', overrides: ['TranState' => 'NOT_AUTHORIZED']));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
        Http::assertNothingSent();
    }

    public function test_a_notification_for_another_entity_is_rejected(): void
    {
        $this->fakeEcollect();
        $invoice = $this->makeInvoice('900123456', 2016);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-016', '900123456', '2016', overrides: ['EntityCode' => 'SOMEONE_ELSE']));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_a_session_token_in_the_notification_is_verified_like_the_webhook_does(): void
    {
        Http::fake([
            '*/getSessionToken' => Http::response(['ReturnCode' => 'SUCCESS', 'SessionToken' => 'verify-token']),
            '*/verifySessionToken' => Http::response(['ReturnCode' => 'FAIL_SESSIONNOTFOUND']),
            '*/getTransactionInformation' => Http::response(['ReturnCode' => 'SUCCESS', 'TranState' => 'OK', 'TransValue' => 50000]),
        ]);
        $invoice = $this->makeInvoice('900123456', 2017);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-017', '900123456', '2017', overrides: ['SessionToken' => 'forged']));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_notification_without_an_active_ecollect_setting_fails(): void
    {
        $this->fakeEcollect();
        tenancy()->central(fn () => ElectronicPaymentSetting::query()->delete());
        $invoice = $this->makeInvoice('900123456', 2018);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-018', '900123456', '2018'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_notification_pays_an_ica_installment_and_queues_the_financiero_voucher(): void
    {
        $this->fakeEcollect(value: 1000000, icaLiquidations: [$this->icaLiquidation()]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-001'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);

        $ica = IcaPayment::firstOrFail();
        $this->assertSame(700001, $ica->financiero_liquidation_id);
        $this->assertSame('900555111', $ica->taxpayer_identification);
        $this->assertNotNull($ica->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-ICA-001',
            'payable_type' => IcaPayment::class,
            'payable_id' => $ica->id,
            'status' => TransactionStatus::SUCCEEDED->value,
        ]);
        Queue::assertPushed(PostElectronicPaymentVoucher::class);
    }

    public function test_ica_notification_with_the_wrong_amount_is_rejected(): void
    {
        $this->fakeEcollect(value: 400000, icaLiquidations: [$this->icaLiquidation()]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-002', transValue: 400000));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
        $this->assertSame(0, $this->succeededPayments());
    }

    public function test_ica_installment_that_financiero_no_longer_offers_is_rejected(): void
    {
        $this->fakeEcollect(value: 600000, icaLiquidations: [$this->icaLiquidation(installment: 2, installments: 2, amount: 600000)]);

        $response = app(PaymentNotificationController::class)->store($this->notifyIca('TICKET-ICA-003', transValue: 600000, installment: '1'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
    }

    public function test_a_second_ticket_for_an_already_recorded_ica_installment_is_not_acknowledged(): void
    {
        $this->fakeEcollect(value: 1000000, icaLiquidations: [$this->icaLiquidation()]);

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
        tenancy()->central(fn () => ElectronicPaymentSetting::query()->update(['settings' => json_encode([
            'test_mode' => true, 'entity_code' => self::ENTITY_CODE, 'api_key' => 'TEST_KEY', 'service_code' => '1001', 'ica_service_code' => '2002',
        ])]));
        $this->fakeEcollect(value: 1000000, icaLiquidations: [$this->icaLiquidation()]);

        $request = $this->notifyRequest('TICKET-ICA-006', '900555111', '700001', 1000000, [
            'DocumentsArray' => [['ServiceCode' => '2002', 'ReferenceArray' => ['900555111', '700001', '1']]],
        ]);

        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);
        $this->assertSame(1, IcaPayment::count());
    }

    public function test_a_service_code_that_is_not_the_ica_one_is_resolved_as_a_property_tax_invoice(): void
    {
        $this->fakeEcollect(value: 1000000, icaLiquidations: [$this->icaLiquidation()]);

        $request = $this->notifyRequest('TICKET-ICA-007', '900555111', '700001', 1000000, [
            'DocumentsArray' => [['ServiceCode' => '01', 'ReferenceArray' => ['900555111', '700001', '1']]],
        ]);

        $this->assertSame('FAIL_SYSTEM', app(PaymentNotificationController::class)->store($request)->getData(true)['ReturnCode']);
        $this->assertSame(0, IcaPayment::count());
    }

    public function test_a_rejected_notification_is_kept_as_an_electronic_payment_for_audit(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->makeInvoice('900123456', 2030);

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
        $this->fakeEcollect();

        app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-031', '900123456', '2031', overrides: ['TranState' => 'NOT_AUTHORIZED']));

        $this->assertSame(TransactionStatus::DECLINED, ElectronicPayment::firstOrFail()->status);
    }

    public function test_retries_of_a_rejected_ticket_reuse_one_row_and_the_accepted_retry_becomes_the_payment(): void
    {
        $invoice = $this->makeInvoice('900123456', 2032);
        $controller = app(PaymentNotificationController::class);

        Http::fake(['*' => Http::response([], 503)]);
        $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032'));
        $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032'));

        $this->assertSame(1, ElectronicPayment::count());
        $this->assertCount(2, collect(ElectronicPayment::first()->service_data)->where('action', 'ecollect_agent_notification'));

        // Earlier stubs win over later ones, so eCollect "comes back" with a fresh client.
        app()->forgetInstance(HttpFactory::class);
        Http::clearResolvedInstance(HttpFactory::class);
        $this->fakeEcollect();
        $response = $controller->store($this->notifyRequest('TICKET-AGENT-032', '900123456', '2032'));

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
        $this->fakeEcollect(value: 100000);
        $this->makeInvoice('900123456', 2033);
        $this->makeInvoice('900123457', 2034);

        app(PaymentNotificationController::class)->store($this->notifyRequest('TICKET-AGENT-033', '', '', 100000, [
            'DocumentsArray' => [
                ['ReferenceArray' => ['900123456', '2033']],
                ['ReferenceArray' => ['900123457', '2034']],
            ],
        ]));

        $payments = ElectronicPayment::where('service_transaction_id', 'TICKET-AGENT-033')->get();

        $this->assertCount(2, $payments);
        $this->assertSame(2, $payments->where('status', TransactionStatus::SUCCEEDED)->count());
        $this->assertSame(2, $payments->whereNotNull('payable_id')->count());
        $this->assertSame([50000, 50000], $payments->map(fn ($payment) => (int) MoneyFactory::toWholeUnitDecimalString($payment->amount))->all());
    }
}
