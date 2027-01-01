<?php

namespace App\Services\Identity;

/**
 * A person's ID number in the one form AMS compares. What the person writes
 * and what each Financiero has typed over the years ("52.123.456",
 * "0052123456", "52123456-1") both go through here, so the rule cannot drift
 * between the two applications. A match is never access by itself.
 */
class DocumentNumber
{
    /**
     * The number in capitals, without separators, leading zeros or the
     * verification digit after a hyphen; null when it cannot be anyone's.
     */
    public static function normalize(?string $value): ?string
    {
        $value = mb_strtoupper(trim(str_replace("\u{A0}", ' ', (string) $value)));

        // Only with six digits before it is what follows the hyphen a
        // verification digit. Without a hyphen nobody can tell it apart.
        if (preg_match('/^([\d.,\s]+)-\s*\d$/', $value, $parts) === 1 && preg_match_all('/\d/', $parts[1]) >= 6) {
            $value = $parts[1];
        }

        $number = ltrim((string) preg_replace('/[^A-Z0-9]/', '', $value), '0');

        return strlen($number) < 4 || preg_match('/^(.)\1*$/', $number) === 1 ? null : $number;
    }

    /**
     * What the audit log keeps of a number.
     */
    public static function lastDigits(?string $number): string
    {
        return $number === null ? '—' : '…'.substr($number, -4);
    }
}
