<?php

namespace App\Office\Services\Treasury;

use App\Office\Models\Treasury\ElectronicPaymentSetting;

/**
 * Reads which kind of document an eCollect ERP Agent reference points at.
 *
 * `Reference2` arrives as the invoice barcode's `8020` field: the 2-digit
 * service code (`01` property tax, `02` ICA, `04` Financiero property tax
 * agreement installment, `03` Financiero other collection, unless the setting
 * overrides them), the 7-digit consecutive (the agreement number for `04`, the
 * collection number for `03`) and a trailing part that is
 * ignored for now, e.g. `010000042111005001`. Some agents send the service code and the
 * consecutive split by a non-digit separator instead, e.g. `01-0000042`; that
 * form is read the same way. The service code in either form always wins over
 * the request's `ServiceCode`, and a code that is none of the configured
 * ones is `unknown`. Whenever `Reference2` is not shaped like either
 * form — a plain consecutive, or absent entirely (an owner-only lookup by
 * `Reference1`) — there is no barcode to read a service code from, so the
 * request's `ServiceCode` is required to pick the kind; a blank one is a
 * hard error (`missing_service_code`) rather than a silent default.
 */
class EcollectAgentReference
{
    private const SERVICE_CODE_LENGTH = 2;

    private const CONSECUTIVE_LENGTH = 7;

    /**
     * @return array{kind: 'property_tax'|'ica'|'agreement_installment'|'other_collection'|'unknown'|'missing_service_code', reference2: ?string}
     */
    public function interpret(?string $serviceCode, ?string $reference2, ?ElectronicPaymentSetting $setting): array
    {
        $propertyTaxCode = $setting?->propertyTaxServiceCode() ?? ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE;
        $icaCode = $setting?->icaServiceCode() ?? ElectronicPaymentSetting::DEFAULT_ICA_SERVICE_CODE;
        $agreementInstallmentCode = $setting?->agreementInstallmentServiceCode() ?? ElectronicPaymentSetting::DEFAULT_AGREEMENT_INSTALLMENT_SERVICE_CODE;

        $otherCollectionsCode = $setting?->otherCollectionsServiceCode() ?? ElectronicPaymentSetting::DEFAULT_OTHER_COLLECTIONS_SERVICE_CODE;

        $barcode = $this->parseBarcodeField($reference2) ?? $this->parseSeparatedField($reference2);

        if ($barcode !== null) {
            $serviceCode = $barcode['service_code'];
            $reference2 = $barcode['consecutive'];

            if (! in_array($serviceCode, [$propertyTaxCode, $icaCode, $agreementInstallmentCode, $otherCollectionsCode], true)) {
                return ['kind' => 'unknown', 'reference2' => $reference2];
            }
        } elseif (blank($serviceCode)) {
            return ['kind' => 'missing_service_code', 'reference2' => $reference2];
        }

        $kind = match ($serviceCode) {
            $icaCode => 'ica',
            $agreementInstallmentCode => 'agreement_installment',
            $otherCollectionsCode => 'other_collection',
            default => 'property_tax',
        };

        return ['kind' => $kind, 'reference2' => $reference2];
    }

    /**
     * @return array{service_code: string, consecutive: string}|null Null when the value is not a barcode field.
     */
    public function parseBarcodeField(?string $reference2): ?array
    {
        $reference2 = trim((string) $reference2);

        if (! ctype_digit($reference2) || strlen($reference2) < self::SERVICE_CODE_LENGTH + self::CONSECUTIVE_LENGTH) {
            return null;
        }

        return [
            'service_code' => substr($reference2, 0, self::SERVICE_CODE_LENGTH),
            'consecutive' => (string) (int) substr($reference2, self::SERVICE_CODE_LENGTH, self::CONSECUTIVE_LENGTH),
        ];
    }

    /**
     * Reads the `NN<separator>consecutive` form, e.g. `01-0000042`.
     *
     * @return array{service_code: string, consecutive: string}|null Null when the value is not in that form.
     */
    public function parseSeparatedField(?string $reference2): ?array
    {
        if (! preg_match('/^(\d{'.self::SERVICE_CODE_LENGTH.'})\D+(\d+)$/', trim((string) $reference2), $matches)) {
            return null;
        }

        return [
            'service_code' => $matches[1],
            'consecutive' => (string) (int) $matches[2],
        ];
    }
}
