<?php

namespace App\Admin\Services\PropertyHealth;

/**
 * Encodes a database row as JSON without losing a byte. Text that is not valid
 * UTF-8 (the very data this tool repairs) would make `json_encode` fail or
 * substitute characters, so such a value is stored base64 under a marker and
 * restored exactly on decode.
 */
class RowCodec
{
    private const MARKER = '__base64';

    /**
     * @param  array<string, mixed>  $row
     */
    public static function encode(array $row): string
    {
        $safe = array_map(
            fn (mixed $value) => is_string($value) && ! mb_check_encoding($value, 'UTF-8')
                ? [self::MARKER => base64_encode($value)]
                : $value,
            $row,
        );

        return json_encode($safe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $json): array
    {
        $row = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return array_map(
            fn (mixed $value) => is_array($value) && array_keys($value) === [self::MARKER]
                ? base64_decode($value[self::MARKER], true)
                : $value,
            $row,
        );
    }

    /**
     * A row that is safe to send to the browser: bytes that are not valid
     * UTF-8 are replaced with U+FFFD (display only, never written back).
     *
     * @param  array<string, mixed>|null  $row
     * @return array<string, mixed>|null
     */
    public static function forDisplay(?array $row): ?array
    {
        return $row === null ? null : array_map(
            fn (mixed $value) => is_string($value) ? mb_scrub($value, 'UTF-8') : $value,
            $row,
        );
    }
}
