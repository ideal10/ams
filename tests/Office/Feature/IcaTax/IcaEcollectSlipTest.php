<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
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
