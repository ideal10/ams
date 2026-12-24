<?php

namespace App\Office\Services\Mipg\QualityDocuments;

/**
 * A version is two numbers, "1.2". They are compared as numbers: the version
 * 1.10 comes after 1.9, which Financiero read the other way round.
 */
final class VersionNumber
{
    public const string FORMAT = '/^\d{1,3}\.\d{1,4}$/';

    /** An unknown version is before any other. */
    public static function isGreater(string $version, string $than): bool
    {
        return self::parts($version) > self::parts($than);
    }

    /** The one suggested after it. */
    public static function next(string $version): string
    {
        [$major, $minor] = self::parts($version);

        return $major < 0 ? '1.0' : $major.'.'.($minor + 1);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function parts(string $version): array
    {
        return preg_match('/^(\d+)(?:\.(\d+))?$/', trim($version), $found) === 1 ? [(int) $found[1], (int) ($found[2] ?? 0)] : [-1, 0];
    }
}
