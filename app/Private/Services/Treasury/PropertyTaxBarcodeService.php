<?php

namespace App\Private\Services\Treasury;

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
 */
class PropertyTaxBarcodeService
{
    public function __construct(protected FinancieroBarcodeConfiguration $barcode_configuration) {}

    /**
     * @return array{raw: string, human: string}|null Null when no active barcode configuration is available.
     */
    public function generate(int $consecutive, Money $amount, CarbonInterface $due_date): ?array
    {
        $config = $this->barcode_configuration->get() ?? (tenant()->codigosbarras === null ? null : (object) tenant()->codigosbarras);

        if ($config === null) {
            return null;
        }

        return $this->fromConfig($config, $consecutive, $amount, $due_date);
    }

    /**
     * Build the barcode strings from an already-resolved `codigosbarras` row.
     *
     * @param  object{codigo: string, codini: string, tipo_barras: int|string}  $config
     * @return array{raw: string, human: string}
     */
    public function fromConfig(object $config, int $consecutive, Money $amount, CarbonInterface $due_date): array
    {
        // Round up to whole currency units, matching v0.1's Round::pesos()
        // (ceil), which is applied to the liquidation total before it ever
        // reaches the barcode or eCollect's TransValue — see MoneyFactory::
        // toWholeUnitDecimalString().
        $amount = (int) MoneyFactory::toWholeUnitDecimalString($amount);

        $raw = \chr(241).$config->codini.$config->codigo.'802001'.
            \sprintf('%07d', $consecutive).'111005001'.
            \chr(241).'3900'.\sprintf('%010d', $amount).
            \chr(241).'96'.$due_date->format('Ymd');

        $human = '('.$config->codini.')'.$config->codigo.'(8020)01'.
            \sprintf('%07d', $consecutive).'111005001'.
            '(3900)'.\sprintf('%010d', $amount).
            '(96)'.$due_date->format('Ymd');

        return ['raw' => $raw, 'human' => $human];
    }
}
