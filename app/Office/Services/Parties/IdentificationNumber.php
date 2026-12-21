<?php

namespace App\Office\Services\Parties;

use App\Enums\IdType;

/**
 * Identification numbers as parties store them: upper case, without spaces,
 * dots, commas or dashes, and a NIT without its verification digit
 * ("900.123.456-7" is "900123456").
 */
final class IdentificationNumber
{
    public static function normalize(?string $number, ?IdType $type = null): string
    {
        $number = strtoupper(trim((string) $number));

        if (in_array($type, [IdType::NIT, IdType::FOREIGN_NIT], true) && preg_match('/^([\d.,\s]+)-\s*\d$/', $number, $matches) === 1) {
            $number = $matches[1];
        }

        return (string) preg_replace('/[\s.,\-]+/', '', $number);
    }

    /**
     * A blank, unknown or made-up number: empty, the IGAC blank type, only
     * zeros, one repeated digit, or shorter than three characters.
     */
    public static function isPlaceholder(string $normalized, ?IdType $type = null): bool
    {
        return $type === IdType::BLANK
            || strlen($normalized) < 3
            || preg_match('/^0+$/', $normalized) === 1
            || preg_match('/^(\d)\1+$/', $normalized) === 1;
    }
}
