<?php

namespace App\Private\Helpers\Treasury;

use Carbon\CarbonInterface;

/**
 * Spanish spell-out helpers for legal treasury documents.
 *
 * Faithful port of the inline `numero_a_letras` function and the formal date
 * formatter from the v0.1 factura_persuasiva / factura_predial_masiva templates.
 */
class SpanishNumberToWords
{
    private const DAYS = [
        1 => 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO',
        'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO',
        'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE', 'TREINTA', 'TREINTA Y UNO',
    ];

    private const MONTHS = [
        1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE',
        'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE',
    ];

    public static function spell(int|float $numero): string
    {
        $numero = (int) $numero;

        $basico = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        $decenas = ['', '', 'veinte', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        $centenas = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

        if ($numero == 0) {
            return 'cero';
        }

        if ($numero < 30) {
            return $basico[$numero];
        }

        if ($numero < 100) {
            $unidades = $numero % 10;

            return $decenas[intdiv($numero, 10)].($unidades ? ' y '.$basico[$unidades] : '');
        }

        if ($numero == 100) {
            return 'cien';
        }

        if ($numero < 1000) {
            $resto = $numero % 100;

            return $centenas[intdiv($numero, 100)].($resto ? ' '.self::spell($resto) : '');
        }

        if ($numero < 2000) {
            $resto = $numero % 1000;

            return 'mil'.($resto ? ' '.self::spell($resto) : '');
        }

        if ($numero < 1000000) {
            $resto = $numero % 1000;
            $parteMil = intdiv($numero, 1000);
            $textoMil = self::spell($parteMil);

            if (str_ends_with($textoMil, 'uno')) {
                $textoMil = substr($textoMil, 0, -1);
            }

            return $textoMil.' mil'.($resto ? ' '.self::spell($resto) : '');
        }

        if ($numero == 1000000) {
            return 'un millón';
        }

        if ($numero < 2000000) {
            $resto = $numero % 1000000;

            return 'un millón'.($resto ? ' '.self::spell($resto) : '');
        }

        if ($numero < 1000000000) {
            $resto = $numero % 1000000;
            $parteMillon = intdiv($numero, 1000000);
            $textoMillon = self::spell($parteMillon);

            if (str_ends_with($textoMillon, 'uno')) {
                $textoMillon = substr($textoMillon, 0, -1);
            }

            return $textoMillon.' millones'.($resto ? ' '.self::spell($resto) : '');
        }

        return (string) $numero;
    }

    /**
     * Amount in words as used by the legal preambles, e.g.
     * "UN MILLÓN QUINIENTOS MIL PESOS".
     */
    public static function spellPesos(int|float $amount): string
    {
        return mb_strtoupper(self::spell((int) floor($amount))).' PESOS';
    }

    /**
     * Formal issuing date, e.g. "a los CINCO (5) días de JULIO del (2026)".
     */
    public static function formalDate(CarbonInterface $date): string
    {
        return 'a los '.self::DAYS[$date->day].' ('.$date->day.') días de '.self::MONTHS[$date->month].' del ('.$date->year.')';
    }
}
