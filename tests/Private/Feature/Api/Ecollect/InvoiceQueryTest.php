<?php

namespace Tests\Private\Feature\Api\Ecollect;

use App\Private\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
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
            'ReferenceArray' => [['Reference2' => '1001']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('SUCCESS', $data['ReturnCode']);
        $this->assertCount(1, $data['RecordsArray']);
        $this->assertSame(['900123456', '1001'], $data['RecordsArray'][0]['ReferenceArray']);
        $this->assertSame('00', $data['RecordsArray'][0]['ItemArray'][0]['ItemCode']);
    }

    public function test_query_by_reference1_returns_owner_invoices(): void
    {
        $this->makeInvoice('900123456', 1002);

        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference1' => '900123456']],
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
            'ReferenceArray' => [['Reference2' => '1003']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('NO_RECORDS', $data['ReturnCode']);
        $this->assertSame([], $data['RecordsArray']);
    }

    public function test_query_with_no_match_returns_no_records(): void
    {
        $request = Request::create('/', 'POST', [
            'ReferenceArray' => [['Reference2' => 'does-not-exist']],
        ]);

        $response = app(InvoiceQueryController::class)->store($request);
        $data = $response->getData(true);

        $this->assertSame('NO_RECORDS', $data['ReturnCode']);
        $this->assertSame([], $data['RecordsArray']);
    }

    public function test_query_requires_reference_array(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $request = Request::create('/', 'POST', []);

        app(InvoiceQueryController::class)->store($request);
    }
}
