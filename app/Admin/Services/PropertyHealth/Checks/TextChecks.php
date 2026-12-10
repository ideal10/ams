<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\TextScanCheck;

/**
 * Checks on the text of the property tables. These read every value in PHP.
 */
class TextChecks
{
    /** Table => text columns scanned. */
    public const COLUMNS = [
        'properties' => ['cadastral_code', 'registration_number'],
        'property_records' => ['address'],
        'property_owners' => ['name', 'identification_number'],
        'property_mutation_lines' => ['cadastral_code', 'address'],
    ];

    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        return [
            new TextScanCheck(
                'text.invalid-utf8', Severity::Blocking, 'Text with invalid UTF-8 bytes',
                [
                    'what' => 'Text values that contain bytes which are not valid UTF-8 (typically Latin-1 text stored without conversion).',
                    'why' => 'Invalid bytes make a JSON response fail, so the page that shows the row errors out instead of showing a wrong accent.',
                    'today' => 'The property, owners or record page fails to load as soon as the damaged row is on the page.',
                    'safe_to_ignore' => 'No. Correct the text (a later step offers repairs).',
                ],
                self::COLUMNS,
                self::invalidUtf8(...),
            ),

            new TextScanCheck(
                'text.mojibake', Severity::Warning, 'Text that looks like mojibake',
                [
                    'what' => 'Valid UTF-8 that contains the typical signs of text decoded twice, such as "Ã±" for "ñ" or "Â" before a symbol.',
                    'why' => 'Names and addresses print wrongly on documents and are not found by a search for the correct spelling.',
                    'today' => 'The wrong characters are displayed and printed as they are stored.',
                    'safe_to_ignore' => 'Yes for rare cosmetic cases. A legitimate "Â" or "Ã" in a real name is possible, so review each.',
                ],
                self::COLUMNS,
                self::mojibake(...),
            ),

            new TextScanCheck(
                'text.whitespace', Severity::Info, 'Stray whitespace and control characters',
                [
                    'what' => 'Values with leading or trailing spaces, repeated spaces, non-breaking spaces or control characters.',
                    'why' => 'Invisible characters stop exact matches (for example a cadastral code with a trailing space is a different code).',
                    'today' => 'Mostly cosmetic. For a cadastral code it can create a duplicate property.',
                    'safe_to_ignore' => 'Yes for names and addresses; no for cadastral codes.',
                ],
                self::COLUMNS,
                self::strayWhitespace(...),
            ),
        ];
    }

    public static function invalidUtf8(string $value): ?string
    {
        return mb_check_encoding($value, 'UTF-8') ? null : 'Invalid UTF-8 bytes';
    }

    public static function mojibake(string $value): ?string
    {
        return mb_check_encoding($value, 'UTF-8') && preg_match('/Ã[\x{0080}-\x{00BF}]|Â[\x{0080}-\x{00BF}]|â€|\x{FFFD}/u', $value) === 1
            ? 'Looks double-encoded'
            : null;
    }

    public static function strayWhitespace(string $value): ?string
    {
        return ! mb_check_encoding($value, 'UTF-8') ? null : match (true) {
            $value !== trim($value) => 'Leading or trailing space',
            str_contains($value, "\u{00A0}") => 'Non-breaking space',
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1 => 'Control character',
            preg_match('/ {2,}/', $value) === 1 => 'Repeated spaces',
            default => null,
        };
    }
}
