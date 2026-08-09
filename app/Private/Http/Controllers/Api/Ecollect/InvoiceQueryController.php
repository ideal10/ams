<?php

namespace App\Private\Http\Controllers\Api\Ecollect;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Consulta de Factura" — eCollect ERP Agent's GetRecordsForPayment.
 */
class InvoiceQueryController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ReferenceArray' => 'required|array|min:1',
            'ReferenceArray.*.Reference1' => 'nullable|string',
            'ReferenceArray.*.Reference2' => 'nullable|string',
        ]);

        try {
            $records = collect($validated['ReferenceArray'])
                ->flatMap(fn (array $reference) => $this->invoices->resolve(
                    $reference['Reference1'] ?? null,
                    $reference['Reference2'] ?? null,
                ))
                ->unique('id')
                ->map(fn (Invoice $invoice) => $this->toRecord($invoice))
                ->values();

            return response()->json([
                'ReturnCode' => $records->isEmpty() ? 'NO_RECORDS' : 'SUCCESS',
                'RecordsArray' => $records,
            ]);
        } catch (\Throwable) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM'], 500);
        }
    }

    private function toRecord(Invoice $invoice): array
    {
        $identificationNumber = $invoice->property?->owners->first()?->identification_number;

        return [
            'ReferenceArray' => [$identificationNumber, (string) $invoice->consecutive],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Factura Nro. {$invoice->consecutive}",
                'FlagDbCr' => '0',
                'ItemValue' => MoneyFactory::toWholeUnitDecimalString($invoice->amount),
            ]],
            'MaxDateArray' => [$invoice->due_date->format('Y-m-d\TH:i:s')],
            'ValueDateArray' => [MoneyFactory::toWholeUnitDecimalString($invoice->amount)],
            'SrvCurrency' => 'COP',
        ];
    }
}
