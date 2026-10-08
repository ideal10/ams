<?php

namespace Tests\Private\Feature\Api\Ecollect;

use App\Private\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

class PaymentNotificationTest extends TenantTestCase
{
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

    private function notifyRequest(string $ticketId, string $reference1, string $reference2, int|string $transValue = 50000): Request
    {
        return Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-001',
            'TransValue' => $transValue,
            'BankProcessDate' => now()->toDateString(),
            'DocumentsArray' => [
                ['ReferenceArray' => [$reference1, $reference2]],
            ],
        ]);
    }

    public function test_notification_marks_invoice_paid(): void
    {
        $invoice = $this->makeInvoice('900123456', 2001);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-001', '900123456', '2001'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertDatabaseHas('electronic_payments', [
            'service_transaction_id' => 'TICKET-AGENT-001',
        ]);
    }

    public function test_duplicate_ticket_id_short_circuits_without_reprocessing(): void
    {
        $invoice = $this->makeInvoice('900123456', 2002);

        $controller = app(PaymentNotificationController::class);
        $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002'));

        $this->assertSame(1, ElectronicPayment::count());

        $response = $controller->store($this->notifyRequest('TICKET-AGENT-002', '900123456', '2002'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertSame(1, ElectronicPayment::count());
    }

    public function test_unmatched_reference_returns_fail_system(): void
    {
        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-003', '900000000', 'does-not-exist'));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(0, ElectronicPayment::count());
    }

    public function test_missing_ticket_id_is_validation_error(): void
    {
        $this->expectException(ValidationException::class);

        $request = Request::create('/', 'POST', []);

        app(PaymentNotificationController::class)->store($request);
    }

    public function test_amount_different_from_the_invoice_total_is_rejected_and_logged(): void
    {
        $invoice = $this->makeInvoice('900123456', 2004);

        Log::shouldReceive('error')->once()->withArgs(fn (string $message) => str_contains($message, 'does not match'));

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-004', '900123456', '2004', transValue: 1000));

        $this->assertSame('FAIL_SYSTEM', $response->getData(true)['ReturnCode']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, ElectronicPayment::count());
    }

    public function test_amount_with_trailing_zero_decimals_matches(): void
    {
        $invoice = $this->makeInvoice('900123456', 2005);

        $response = app(PaymentNotificationController::class)
            ->store($this->notifyRequest('TICKET-AGENT-005', '900123456', '2005', transValue: '50000.00'));

        $this->assertSame('SUCCESS', $response->getData(true)['ReturnCode']);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_one_ticket_can_settle_several_invoices_when_the_amount_is_their_sum(): void
    {
        $first = $this->makeInvoice('900123456', 2006);
        $second = $this->makeInvoice('900123457', 2007);

        $request = Request::create('/', 'POST', [
            'TicketId' => 'TICKET-AGENT-006',
            'TransValue' => 100000,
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
}
