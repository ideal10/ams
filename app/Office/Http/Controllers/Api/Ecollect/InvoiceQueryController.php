<?php

namespace App\Office\Http\Controllers\Api\Ecollect;

use App\Http\Controllers\Controller;
use App\Models\ElectronicPaymentSetting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Treasury\EcollectAgentAgreementInstallmentLookupService;
use App\Office\Services\Treasury\EcollectAgentIcaLookupService;
use App\Office\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Office\Services\Treasury\EcollectAgentOtherCollectionLookupService;
use App\Office\Services\Treasury\EcollectAgentReference;
use App\Office\Services\Treasury\IcaTax\EcollectIcaSlipLookup;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * "Consulta de Factura" — eCollect ERP Agent's GetRecordsForPayment.
 *
 * A reference whose `ServiceCode` is the tenant's ICA service code is looked
 * up in Financiero's ICA liquidations, one with the agreement installment code
 * in Financiero's property tax agreements, one with the other collections code
 * in Financiero's other collections; anything else is a property tax invoice.
 */
class InvoiceQueryController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices,
        protected EcollectAgentIcaLookupService $icaPayments,
        protected EcollectAgentAgreementInstallmentLookupService $agreementInstallments,
        protected EcollectAgentOtherCollectionLookupService $otherCollections,
        protected EcollectAgentReference $references,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ReferenceArray' => 'required|array|min:1',
            'ReferenceArray.*.Reference1' => 'nullable|string',
            'ReferenceArray.*.Reference2' => 'nullable|string',
            'ReferenceArray.*.Reference3' => 'nullable|string',
            'ReferenceArray.*.ServiceCode' => 'nullable|string',
        ]);

        try {
            $setting = app(ElectronicPaymentService::class)->latestSettingForType('ecollect');

            $records = collect($validated['ReferenceArray'])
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
     * @param  array<string, mixed>  $reference
     * @return Collection<int, array<string, mixed>>
     */
    private function recordsFor(array $reference, ?ElectronicPaymentSetting $setting)
    {
        ['kind' => $kind, 'reference2' => $reference2] = $this->references->interpret($reference['ServiceCode'] ?? null, $reference['Reference2'] ?? null, $setting);

        if ($kind === 'missing_service_code') {
            throw new RuntimeException('ServiceCode is required when Reference2 is not a barcode field.');
        }

        if ($kind === 'unknown') {
            return collect();
        }

        if ($kind === 'agreement_installment') {
            return $this->agreementInstallments
                ->resolve($reference['Reference1'] ?? null, $reference2, $reference['Reference3'] ?? null)
                ->map(fn (array $installment) => $this->toAgreementInstallmentRecord($installment, $reference['Reference2'] ?? null, $setting));
        }

        if ($kind === 'other_collection') {
            return $this->otherCollections
                ->resolve($reference['Reference1'] ?? null, $reference2)
                ->map(fn (array $collection) => $this->toOtherCollectionRecord($collection, $reference['Reference2'] ?? null, $setting));
        }

        if ($kind === 'ica' && EcollectIcaSlipLookup::applies()) {
            return app(EcollectIcaSlipLookup::class)
                ->resolve($reference['Reference1'] ?? null, $reference2)
                ->map(fn (PaymentSlip $slip) => $this->toIcaSlipRecord($slip, $reference['Reference2'] ?? null, $setting));
        }

        if ($kind === 'ica') {
            return $this->icaPayments
                ->resolve($reference['Reference1'] ?? null, $reference2, $reference['Reference3'] ?? null)
                ->map(fn (IcaPayment $payment) => $this->toIcaRecord($payment, $reference['Reference2'] ?? null, $setting));
        }

        return $this->invoices
            ->resolve($reference['Reference1'] ?? null, $reference2)
            ->unique('id')
            ->map(fn (Invoice|AuthorizedInvoice $invoice) => $this->toRecord($invoice, $reference['Reference2'] ?? null, $setting));
    }

    /**
     * eCollect echoes `GetRecordsForPayment`'s `ReferenceArray` back verbatim
     * in `NotifyPayments`, so when a barcode field was received, that same
     * barcode format must go back, not the consecutive it decodes to.
     */
    private function toRecord(Invoice|AuthorizedInvoice $invoice, ?string $rawReference2, ?ElectronicPaymentSetting $setting): array
    {
        $identificationNumber = $invoice->property?->owners->first()?->identification_number;

        return [
            ...$this->recordFields($setting?->propertyTaxServiceCode() ?? ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE),
            'ReferenceArray' => [$identificationNumber, $rawReference2 ?? (string) $invoice->consecutive],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Factura Nro. {$invoice->consecutive}",
                'FlagDbCr' => '0',
                'ItemValue' => MoneyFactory::toWholeUnitDecimalString($invoice->amount),
            ]],
            'MaxDateArray' => [$this->endOfDay(LocalDate::of($invoice->due_date))],
            'ValueDateArray' => [MoneyFactory::toWholeUnitDecimalString($invoice->amount)],
            'SrvCurrency' => 'COP',
        ];
    }

    /**
     * Financiero reports no due date for an ICA liquidation, and its interest
     * is fixed when it is liquidated, so the installment can be paid for its
     * stated value until the end of the current year.
     *
     * `Reference2` is echoed back the same way as in `toRecord()`: verbatim
     * when a barcode field was received, falling back to the liquidation id
     * only when there was no raw reference to echo.
     */
    private function toIcaRecord(IcaPayment $payment, ?string $rawReference2, ?ElectronicPaymentSetting $setting): array
    {
        $value = MoneyFactory::toWholeUnitDecimalString($payment->amount);

        return [
            ...$this->recordFields($setting?->icaServiceCode() ?? ElectronicPaymentSetting::DEFAULT_ICA_SERVICE_CODE),
            'ReferenceArray' => [
                $payment->taxpayer_identification,
                $rawReference2 ?? (string) $payment->financiero_liquidation_id,
                (string) $payment->installment,
            ],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Industria y Comercio {$payment->fiscal_year} cuota {$payment->installment} de {$payment->installments}",
                'FlagDbCr' => '0',
                'ItemValue' => $value,
            ]],
            'MaxDateArray' => [$this->endOfThisYear()],
            'ValueDateArray' => [$value],
            'SrvCurrency' => 'COP',
        ];
    }

    /**
     * An AMS ICA payment slip: payable for its total until it expires.
     */
    private function toIcaSlipRecord(PaymentSlip $slip, ?string $rawReference2, ?ElectronicPaymentSetting $setting): array
    {
        $value = MoneyFactory::toWholeUnitDecimalString($slip->total);
        $declaration = $slip->declaration;

        return [
            ...$this->recordFields($setting?->icaServiceCode() ?? ElectronicPaymentSetting::DEFAULT_ICA_SERVICE_CODE),
            'ReferenceArray' => [$declaration->taxpayer_identification, $rawReference2 ?? (string) $slip->number],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Industria y Comercio {$declaration->fiscal_year} recibo {$slip->number}",
                'FlagDbCr' => '0',
                'ItemValue' => $value,
            ]],
            'MaxDateArray' => [$slip->expires_on->format('Y-m-d').'T23:59:59'],
            'ValueDateArray' => [$value],
            'SrvCurrency' => 'COP',
        ];
    }

    /**
     * A Financiero agreement installment, which AMS does not model. Its
     * `Reference2` is echoed back the same way as in `toRecord()`, falling
     * back to the agreement number. Financiero's due date is kept while it is
     * still ahead; a past one, or a legacy `--`, is payable until the end of
     * the current year, like an ICA installment.
     *
     * @param  array<string, mixed>  $installment
     */
    private function toAgreementInstallmentRecord(array $installment, ?string $rawReference2, ?ElectronicPaymentSetting $setting): array
    {
        $value = MoneyFactory::toWholeUnitDecimalString(EcollectAgentAgreementInstallmentLookupService::amount($installment));

        return [
            ...$this->recordFields($setting?->agreementInstallmentServiceCode() ?? ElectronicPaymentSetting::DEFAULT_AGREEMENT_INSTALLMENT_SERVICE_CODE),
            'ReferenceArray' => [
                (string) $installment['tercero'],
                $rawReference2 ?? (string) $installment['idacuerdo'],
                (string) $installment['installment'],
            ],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Acuerdo de pago {$installment['idacuerdo']} cuota {$installment['installment']} de {$installment['installments']}",
                'FlagDbCr' => '0',
                'ItemValue' => $value,
            ]],
            'MaxDateArray' => [$this->agreementInstallmentMaxDate((string) $installment['due_date'])],
            'ValueDateArray' => [$value],
            'SrvCurrency' => 'COP',
        ];
    }

    /**
     * A Financiero other collection, which AMS does not model. Financiero
     * reports no due date for it, so it can be paid for its stated value until
     * the end of the current year, like an ICA installment. `Reference2` is
     * echoed back the same way as in `toRecord()`, falling back to the
     * collection number.
     *
     * @param  array<string, mixed>  $collection
     */
    private function toOtherCollectionRecord(array $collection, ?string $rawReference2, ?ElectronicPaymentSetting $setting): array
    {
        $value = MoneyFactory::toWholeUnitDecimalString(EcollectAgentOtherCollectionLookupService::amount($collection));

        return [
            ...$this->recordFields($setting?->otherCollectionsServiceCode() ?? ElectronicPaymentSetting::DEFAULT_OTHER_COLLECTIONS_SERVICE_CODE),
            'ReferenceArray' => [
                (string) $collection['tercero'],
                $rawReference2 ?? (string) $collection['id_recaudo'],
            ],
            'ItemArray' => [[
                'ItemCode' => '00',
                'ItemDesc' => "Otros recaudos {$collection['id_recaudo']}: {$collection['concept']}",
                'FlagDbCr' => '0',
                'ItemValue' => $value,
            ]],
            'MaxDateArray' => [$this->endOfThisYear()],
            'ValueDateArray' => [$value],
            'SrvCurrency' => 'COP',
        ];
    }

    private function agreementInstallmentMaxDate(string $dueDate): string
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $dueDate)?->format('Y-m-d')
            : null;

        return $day !== null && $day >= LocalDate::today() ? $this->endOfDay($day) : $this->endOfThisYear();
    }

    private function endOfThisYear(): string
    {
        return $this->endOfDay(LocalDate::at()->year.'-12-31');
    }

    /**
     * eCollect reads a maximum date on the entity's clock: the last second of
     * the day (`Y-m-d`).
     */
    private function endOfDay(string $day): string
    {
        return $day.'T23:59:59';
    }

    /**
     * @return array<string, string>
     */
    private function recordFields(?string $serviceCode): array
    {
        return array_filter([
            'ServiceCode' => $serviceCode,
            'FlagDbCr' => '0',
        ], fn ($value) => filled($value));
    }
}
