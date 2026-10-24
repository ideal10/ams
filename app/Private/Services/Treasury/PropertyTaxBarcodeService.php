<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Services\Financiero\Treasury\FinancieroBarcodeConfiguration;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Money\Money;

/**
 * GS1-128 payment barcode generation for property tax invoices.
 *
 * Faithful port of the v0.1 FacturaPredial::generateBarcode(): the bank
 * barcode configuration (EAN prefix, entity code and format variant) lives
 * in the `codigosbarras` table of the Financiero system — a separate
 * product AMS integrates with through the Financiero bridge
 * (FinancieroBarcodeConfiguration). chr(241) is the FNC1 separator required by the GS1-128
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

    public function __construct(protected FinancieroBarcodeConfiguration $barcode_configuration) {}

    /**
     * @return array{raw: string, human: string}|null Null when no active barcode configuration is available.
     */
    public function generate(int $consecutive, Money $amount, CarbonInterface $due_date): ?array
    {
        $config = $this->barcode_configuration->get();

        if ($config === null) {
            return null;
        }

        return $this->fromConfig($config, $consecutive, $amount, $due_date, $this->serviceCode());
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
     * Build the barcode strings from an already-resolved `codigosbarras` row.
     *
     * @param  object{codigo: string, codini: string, tipo_barras: int|string}  $config
     * @return array{raw: string, human: string}
     */
    public function fromConfig(object $config, int $consecutive, Money $amount, CarbonInterface $due_date, string $service_code = ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE): array
    {
        // Round up to whole currency units, matching v0.1's Round::pesos()
        // (ceil), which is applied to the liquidation total before it ever
        // reaches the barcode or eCollect's TransValue — see MoneyFactory::
        // toWholeUnitDecimalString().
        $amount = (int) MoneyFactory::toWholeUnitDecimalString($amount);

        $service_code = \str_pad(\substr($service_code, 0, 2), 2, '0', STR_PAD_LEFT);
        $bank_account = tenant()->bank_account ?: self::DEFAULT_BANK_ACCOUNT;

        $raw = \chr(241).$config->codini.$config->codigo.'8020'.$service_code.
            \sprintf('%07d', $consecutive).$bank_account.
            \chr(241).'3900'.\sprintf('%010d', $amount).
            \chr(241).'96'.$due_date->format('Ymd');

        $human = '('.$config->codini.')'.$config->codigo.'(8020)'.$service_code.
            \sprintf('%07d', $consecutive).$bank_account.
            '(3900)'.\sprintf('%010d', $amount).
            '(96)'.$due_date->format('Ymd');

        return ['raw' => $raw, 'human' => $human];
    }
}
