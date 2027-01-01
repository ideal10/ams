<?php

namespace Tests\Office\Feature\IcaTax;

use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * With `ica-tax` on, eCollect's ICA service code reads AMS payment slips:
 * the query returns an open slip for its total until it expires, and the
 * notification pays it (which queues the receipt for Financiero).
 */
class IcaEcollectSlipTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    private const string ICA_SERVICE_CODE = '02';

    private OfficeUser $user;

    private PaymentSlip $slip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 10:00:00');
        $this->financieroBooksIca();

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => ['test_mode' => true, 'api_key' => 'TEST_KEY', 'service_code' => '1001'],
        ]));

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->setUpIcaTax();
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), (string) $this->user->id);
        $this->slip = app(PaymentSlipService::class)->issue($declaration, now()->addDays(10), (string) $this->user->id);
    }

    public function test_the_query_returns_the_open_slip(): void
    {
        $data = $this->queryGateway('900123456', (string) $this->slip->number);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);
        $this->assertSame(['900123456', (string) $this->slip->number], $data['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('728000', $data['RecordsArray'][0]['ValueDateArray'][0]);
        $this->assertSame('2025-03-11T23:59:59', $data['RecordsArray'][0]['MaxDateArray'][0]);
    }

    public function test_the_query_ignores_another_taxpayer_and_expired_slips(): void
    {
        $this->assertSame([], $this->queryGateway('800000001', (string) $this->slip->number)['RecordsArray'] ?? []);

        $this->travel(11)->days();
        $this->assertSame([], $this->queryGateway('900123456', (string) $this->slip->number)['RecordsArray'] ?? []);
    }

    public function test_the_notification_pays_the_slip(): void
    {
        $response = app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-1', 728000));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(PaymentSlipStatus::PAID, $this->slip->refresh()->status);
        $this->assertSame('eCollect TICKET-ICA-1', $this->slip->payment_reference);

        $payment = ElectronicPayment::query()->where('service_transaction_id', 'TICKET-ICA-1')->sole();
        $this->assertSame([TransactionStatus::SUCCEEDED, 'ica-slip:'.$this->slip->number], [$payment->status, $payment->external_reference]);
        Http::assertSent(fn ($request) => ($request['operation'] ?? null) === 'receipt');
    }

    /** The gateway has the money: staff undo only what they recorded. */
    public function test_an_online_payment_is_not_undone(): void
    {
        app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-1', 728000));
        $receipt = FinancieroPosting::query()->where('postable_id', $this->slip->id)->sole();
        $this->assertArrayNotHasKey('user_document', $receipt->payload);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_payment_slips.undo_payment', $this->slip), [], ['X-Inertia' => 'true'])
            ->assertSessionHas('office.error');
        $this->assertSame([PaymentSlipStatus::PAID, 1], [$this->slip->refresh()->status, FinancieroPosting::query()->where('postable_id', $this->slip->id)->count()]);
    }

    /** At 23:30 of the last day UTC is already on the next one. */
    public function test_a_slip_is_payable_until_its_last_day_ends(): void
    {
        $this->travelTo('2025-03-12 04:30:00');
        $this->assertSame('728000', $this->queryGateway('900123456', (string) $this->slip->number)['RecordsArray'][0]['ValueDateArray'][0]);

        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-1', 728000))->getData(true)['ReturnCode']);
        $this->assertSame('2025-03-11', $this->slip->refresh()->paid_at->toDateString());
        $this->assertSame('2025-03-11', FinancieroPosting::query()->where('postable_id', $this->slip->id)->sole()->payload['date']);
    }

    public function test_staff_find_the_payment_of_a_slip_among_the_online_payments(): void
    {
        app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-1', 728000));
        $payment = ElectronicPayment::query()->where('service_transaction_id', 'TICKET-ICA-1')->sole();
        $list = fn (array $query): array => array_column($this->actingAs($this->user, 'office')
            ->get(route('office.treasury.electronic_payments.index', $query))->assertOk()->inertiaProps('payments.data'), 'id');

        $this->assertSame([$payment->id], $list(['kind' => 'ica_tax']));
        $this->assertSame([$payment->id], $list(['search' => '900123456']));
        $this->assertSame([], $list(['kind' => 'unidentified']));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.electronic_payments.show', $payment))
            ->assertInertia(fn ($page) => $page
                ->where('payment.kind', 'ica_tax')
                ->where('payment.concept', "Recibo de ICA {$this->slip->number}")
                ->where('payment.taxpayer', '900123456')
                ->where('payment.ica_declaration_id', $this->slip->declaration_id)
                ->where('payment.history', fn ($history): bool => collect($history)->contains('label', 'Recibo de ICA pagado')));
    }

    /** The gateway quotes and collects whole pesos; what is charged and booked is the same. */
    public function test_what_is_collected_is_what_is_charged_and_booked(): void
    {
        $draft = app(IcaFilingService::class)->draft($this->taxpayer, FormType::ANNUAL, 2023, null, ActivityType::COMMERCIAL, $this->icaInput([39 => '1000.50']));
        $declaration = app(IcaFilingService::class)->file($draft, (string) $this->user->id);
        $this->slip = app(PaymentSlipService::class)->issue($declaration, now()->addDays(10), (string) $this->user->id);

        $quoted = $this->queryGateway('900123456', (string) $this->slip->number)['RecordsArray'][0]['ValueDateArray'][0];
        $this->assertSame('SUCCESS', app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-1', (int) $quoted))->getData(true)['ReturnCode']);

        $receipt = FinancieroPosting::query()->where('postable_id', $this->slip->id)->sole();
        $payment = ElectronicPayment::query()->where('service_transaction_id', 'TICKET-ICA-1')->sole();
        $this->assertSame(['729001', '729001.00', '729001.00', '729001.00'], [
            $quoted,
            MoneyFactory::toDecimalString($payment->amount),
            MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString((string) $receipt->payload['total'])),
            MoneyFactory::toDecimalString($declaration->total_payable),
        ]);
    }

    public function test_a_different_amount_is_rejected_and_the_slip_stays_open(): void
    {
        $response = app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-2', 700000));

        $this->assertNotSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(PaymentSlipStatus::OPEN, $this->slip->refresh()->status);
    }

    public function test_a_paid_slip_is_not_paid_again(): void
    {
        app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-3', 728000));
        $response = app(PaymentNotificationController::class)->store($this->notify('TICKET-ICA-4', 728000));

        $this->assertNotSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::query()->where('status', TransactionStatus::SUCCEEDED)->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function queryGateway(string $reference1, string $reference2): array
    {
        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => $reference1, 'Reference2' => $reference2, 'ServiceCode' => self::ICA_SERVICE_CODE]],
        ]);

        return app(InvoiceQueryController::class)->store($request)->getData(true);
    }

    private function notify(string $ticketId, int $value): Request
    {
        return Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-ICA',
            'TransValue' => $value,
            'BankProcessDate' => now()->toDateString(),
            'DocumentsArray' => [['ServiceCode' => self::ICA_SERVICE_CODE, 'ReferenceArray' => ['900123456', (string) $this->slip->number]]],
        ]);
    }
}
