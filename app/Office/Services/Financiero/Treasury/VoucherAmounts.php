<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\BridgeException;

/**
 * What a document's amounts must meet before AMS sends them to be booked.
 * Financiero books each concept and checks the total, so amounts that do not
 * add up are refused here, where the document can still be corrected.
 */
class VoucherAmounts
{
    /**
     * @return list<array<string, int|string|null>> the document's amounts per fiscal year
     *
     * @throws BridgeException when they cannot be told in whole pesos
     */
    public static function of(Invoice|AuthorizedInvoice|Agreement|Forgiveness|Exemption $document): array
    {
        try {
            return $document->yearAmounts();
        } catch (PropertyTaxCalculationException $exception) {
            throw self::mismatch($exception->getMessage());
        }
    }

    /**
     * Every detail adds up, and all of them plus the charge add up to each of
     * the given amounts.
     *
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $assessments  as `YearAmounts::assessments()` returns them
     * @param  array<string, string>  $amounts  in whole pesos, by what staff call them
     *
     * @throws BridgeException
     */
    public static function assertAddUp(array $assessments, array $amounts, string $administrativeCharge = '0'): void
    {
        $sum = self::pesos('el cargo administrativo', $administrativeCharge);

        foreach ($assessments as ['fiscal_year' => $year, 'details' => $details]) {
            foreach ($details as $detail) {
                $parts = array_map(fn (string $amount): int => self::pesos("la vigencia {$year}", $amount), array_diff_key($detail, ['type' => true]));

                if ($parts['interest_discount'] > $parts['interest'] || $parts['total'] !== $parts['net_value'] + $parts['interest'] - $parts['interest_discount']) {
                    throw self::mismatch("Los valores de la vigencia {$year} no suman su total.");
                }

                $sum += $parts['total'];
            }
        }

        foreach ($amounts as $name => $amount) {
            if (self::pesos($name, $amount) !== $sum) {
                throw self::mismatch("Las vigencias suman {$sum} y {$name} es {$amount}.");
            }
        }
    }

    public static function mismatch(string $message): BridgeException
    {
        return BridgeException::refused('data.amount_mismatch', $message);
    }

    /**
     * @throws BridgeException when it is not a whole amount, zero or more
     */
    private static function pesos(string $name, string $amount): int
    {
        if (! ctype_digit($amount)) {
            throw self::mismatch("Un valor de {$name} no es un número entero de pesos: {$amount}.");
        }

        return (int) $amount;
    }
}
