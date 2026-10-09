<?php

namespace App\Private\Services\Treasury;

use Carbon\CarbonInterface;
use Throwable;

/**
 * GS1-128 payment barcode generation for property tax invoices.
 *
 * Faithful port of the v0.1 FacturaPredial::generateBarcode(): the bank
 * barcode configuration (EAN prefix, entity code and format variant) lives
 * in the `codigosbarras` table of the Financiero system — a separate
 * product AMS integrates with through the tenant's legacyDatabase()
 * connection. chr(241) is the FNC1 separator required by the GS1-128
 * symbology.
 */
class PropertyTaxBarcodeService
{
    /**
     * @param  string  $amount  Full-precision decimal string (e.g. from
     *                          `MoneyFactory::toDecimalString()`); truncated
     *                          (not rounded) to whole currency units internally
     *                          to preserve the legacy `floor()`-based barcode
     *                          contract even though other display surfaces
     *                          now round up.
     * @return array{raw: string, human: string}|null Null when the legacy
     *                                                database or an active barcode configuration is unavailable.
     */
    public function generate(int $consecutive, string $amount, CarbonInterface $due_date): ?array
    {
        $config = null;

        try {
            $db = tenant()->legacyDatabase();

            $config = $db->table('codigosbarras')
                ->where('estado', 'S')
                ->where('tipo', '01')
                ->first(['codigo', 'codini']);

            tenant()->legacyDatabaseClose();
        } catch (Throwable) {
        }

        if ($config === null) {
            $config = (object) tenant()->codigosbarras;
        }

        if ($config === null) {
            return null;
        }

        return $this->fromConfig($config, $consecutive, $amount, $due_date);
    }

    /**
     * Build the barcode strings from an already-resolved `codigosbarras` row.
     *
     * @param  object{codigo: string, codini: string, tipo_barras: int|string}  $config
     * @param  string  $amount  Full-precision decimal string; truncated (not
     *                          rounded) to whole currency units, see `generate()`.
     * @return array{raw: string, human: string}
     */
    public function fromConfig(object $config, int $consecutive, string $amount, CarbonInterface $due_date): array
    {
        // Truncate via string split (not (int) floor((float) $amount)) to avoid
        // float-precision edge cases at large amounts.
        $amount = (int) explode('.', $amount, 2)[0];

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
