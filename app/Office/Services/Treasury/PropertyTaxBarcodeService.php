<?php

namespace App\Office\Services\Treasury;

use App\Models\ElectronicPaymentSetting;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Money\Money;

/**
 * GS1-128 payment barcode generation for property tax invoices.
 *
 * Faithful port of the v0.1 FacturaPredial::generateBarcode(). The bank
 * barcode prefix (application identifier) and entity code are the tenant's
 * property tax document settings (DocumentSetting), imported from Financiero's
 * `codigosbarras` table. chr(241) is the FNC1 separator required by the GS1-128
 * symbology.
 *
 * The `8020` segment is the 2-digit eCollect ERP Agent service code (`01` is
 * property tax, `02` is ICA) followed by the 7-digit consecutive, so eCollect
 * can tell which document a scanned barcode pays. The tenant's eCollect
 * setting can override the property tax code.
 */
class PropertyTaxBarcodeService
{
    public const string DEFAULT_BANK_ACCOUNT = '111005001';

    private ?string $service_code = null;

    /**
     * @return array{raw: string, human: string}|null Null when the tenant has no barcode prefix and code configured.
     */
    public function generate(int $consecutive, Money $amount, CarbonInterface $due_date): ?array
    {
        $settings = DocumentSetting::current();

        if (! $settings->hasBarcode()) {
            return null;
        }

        return $this->fromCodes($settings->barcode_prefix, $settings->barcode_code, $consecutive, $amount, $due_date, $this->serviceCode());
    }

    /**
     * The tenant's property tax service code, looked up once per service.
     */
    private function serviceCode(): string
    {
        return $this->service_code ??= app(ElectronicPaymentService::class)
            ->latestSettingForType('ecollect')?->propertyTaxServiceCode()
            ?? ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE;
    }

    /**
     * Build the barcode strings from the bank barcode prefix (application
     * identifier, `codigosbarras.codini` in Financiero) and the entity code
     * (`codigosbarras.codigo`).
     *
     * @return array{raw: string, human: string}
     */
    public function fromCodes(string $prefix, string $entity_code, int $consecutive, Money $amount, CarbonInterface $due_date, string $service_code = ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE): array
    {
        // Round up to whole currency units, matching v0.1's Round::pesos()
        // (ceil), which is applied to the liquidation total before it ever
        // reaches the barcode or eCollect's TransValue — see MoneyFactory::
        // toWholeUnitDecimalString().
        $amount = (int) MoneyFactory::toWholeUnitDecimalString($amount);

        $service_code = \str_pad(\substr($service_code, 0, 2), 2, '0', STR_PAD_LEFT);
        $bank_account = EntitySetting::current()->bank_account ?: self::DEFAULT_BANK_ACCOUNT;
        // The last day to pay, as the document prints it.
        $pay_by = LocalDate::at($due_date)->format('Ymd');

        $raw = \chr(241).$prefix.$entity_code.'8020'.$service_code.
            \sprintf('%07d', $consecutive).$bank_account.
            \chr(241).'3900'.\sprintf('%010d', $amount).
            \chr(241).'96'.$pay_by;

        $human = '('.$prefix.')'.$entity_code.'(8020)'.$service_code.
            \sprintf('%07d', $consecutive).$bank_account.
            '(3900)'.\sprintf('%010d', $amount).
            '(96)'.$pay_by;

        return ['raw' => $raw, 'human' => $human];
    }
}
