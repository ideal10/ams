<?php

namespace Tests\Private\Feature\Api\Ecollect;

use App\Private\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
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

    private function notifyRequest(string $ticketId, string $reference1, string $reference2): Request
    {
        return Request::create('/', 'POST', [
            'TicketId' => $ticketId,
            'TrazabilityCode' => 'TRZ-001',
            'TransValue' => 50000,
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
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $request = Request::create('/', 'POST', []);

        app(PaymentNotificationController::class)->store($request);
    }
}
