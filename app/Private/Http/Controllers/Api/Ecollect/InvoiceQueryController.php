<?php

namespace App\Private\Http\Controllers\Api\Ecollect;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\IcaPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Treasury\EcollectAgentIcaLookupService;
use App\Private\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Private\Services\Treasury\EcollectAgentReference;
use App\Private\Services\Treasury\ElectronicPaymentService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * "Consulta de Factura" — eCollect ERP Agent's GetRecordsForPayment.
 *
 * A reference whose `ServiceCode` is the tenant's ICA service code is looked
 * up in Financiero's ICA liquidations; anything else is a property tax invoice.
 */
class InvoiceQueryController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices,
        protected EcollectAgentIcaLookupService $icaPayments,
        protected EcollectAgentReference $references,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ReferenceArray' => 'required|array|min:1',
            'ReferenceArray.*.EntityCode' => 'nullable|string',
            'ReferenceArray.*.Reference1' => 'nullable|string',
            'ReferenceArray.*.Reference2' => 'nullable|string',
            'ReferenceArray.*.Reference3' => 'nullable|string',
            'ReferenceArray.*.ServiceCode' => 'nullable|string',
        ]);

        try {
            $setting = app(ElectronicPaymentService::class)->latestSettingForType('ecollect');

            $records = collect($validated['ReferenceArray'])
                ->filter(fn (array $reference) => $this->isForThisEntity($reference, $setting))
                ->flatMap(fn (array $reference) => $this->recordsFor($reference, $setting))
                ->values();

            $returnCode = $records->isEmpty() ? 'NO_RECORDS' : 'SUCCESS';

            Log::info('eCollect ERP Agent query answered.', [
                'references' => $validated['ReferenceArray'],
                'return_code' => $returnCode,
                'records' => $records->count(),
            ]);

            return response()->json([
                'ReturnCode' => $returnCode,
                'RecordsArray' => $records,
            ]);
        } catch (\Throwable $e) {
            Log::error('eCollect ERP Agent query failed: '.$e->getMessage(), [
                'references' => $validated['ReferenceArray'],
                'exception' => $e,
            ]);

            return response()->json(['ReturnCode' => 'FAIL_SYSTEM'], 500);
        }
    }

    /**
     * A reference naming another entity is not ours to answer.
     *
     * @param  array<string, mixed>  $reference
     */
    private function isForThisEntity(array $reference, ?ElectronicPaymentSetting $setting): bool
    {
        return blank($reference['EntityCode'] ?? null)
            || blank($setting?->entity_code)
            || $reference['EntityCode'] === $setting->entity_code;
    }

    /**
     * @param  array<string, mixed>  $reference
     * @return Collection<int, array<string, mixed>>
     */
    private function recordsFor(array $reference, ?ElectronicPaymentSetting $setting)
    {
        ['kind' => $kind, 'reference2' => $reference2] = $this->references->interpret($reference['ServiceCode'] ?? null, $reference['Reference2'] ?? null, $setting);

        if ($kind === 'unknown') {
            return collect();
        }

        if ($kind === 'ica') {
            return $this->icaPayments
                ->resolve($reference['Reference1'] ?? null, $reference2, $reference['Reference3'] ?? null)
                ->map(fn (IcaPayment $payment) => $this->toIcaRecord($payment, $setting));
        }

        return $this->invoices
            ->resolve($reference['Reference1'] ?? null, $reference2)
            ->unique('id')
            ->map(fn (Invoice $invoice) => $this->toRecord($invoice, $setting));
    }

    private function toRecord(Invoice $invoice, ?ElectronicPaymentSetting $setting): array
    {
        $identificationNumber = $invoice->property?->owners->first()?->identification_number;

        return [
            ...$this->entityFields($setting?->propertyTaxServiceCode() ?? ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE, $setting),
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

    /**
     * Financiero reports no due date for an ICA liquidation, and its interest
     * is fixed when it is liquidated, so the installment can be paid for its
     * stated value until the end of the current year.
     */
    private function toIcaRecord(IcaPayment $payment, ?ElectronicPaymentSetting $setting): array
    {
        $value = MoneyFactory::toWholeUnitDecimalString($payment->amount);

        return [
            ...$this->entityFields($setting?->icaServiceCode() ?? ElectronicPaymentSetting::DEFAULT_ICA_SERVICE_CODE, $setting),
            'ReferenceArray' => [
                $payment->taxpayer_identification,
                (string) $payment->financiero_liquidation_id,
                (string) $payment->installment,
            ],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Industria y Comercio {$payment->fiscal_year} cuota {$payment->installment} de {$payment->installments}",
                'FlagDbCr' => '0',
                'ItemValue' => $value,
            ]],
            'MaxDateArray' => [now()->endOfYear()->format('Y-m-d\TH:i:s')],
            'ValueDateArray' => [$value],
            'SrvCurrency' => 'COP',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function entityFields(?string $serviceCode, ?ElectronicPaymentSetting $setting): array
    {
        return array_filter([
            'EntityCode' => $setting?->entity_code,
            'ServiceCode' => $serviceCode,
            'FlagDbCr' => '0',
        ], fn ($value) => filled($value));
    }
}
