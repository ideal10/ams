<?php

namespace App\Office\Services\Parties;

use Illuminate\Support\Str;

/**
 * Whether two names are close enough to be the same party: equal once
 * accents, punctuation and spacing are ignored, one's words all in the other
 * ("JUAN PEREZ" and "JUAN CARLOS PEREZ GOMEZ"), or at least 75% alike
 * (typos). "JUAN PEREZ" and "MARIA PEREZ" are not.
 */
final class NameSimilarity
{
    private const float MIN_PERCENT = 75.0;

    public static function isClose(?string $first, ?string $second): bool
    {
        $first = self::normalize($first);
        $second = self::normalize($second);

        if ($first === '' || $second === '') {
            return false;
        }
        if ($first === $second) {
            return true;
        }

        $firstWords = array_unique(explode(' ', $first));
        $secondWords = array_unique(explode(' ', $second));
        if (array_diff($firstWords, $secondWords) === [] || array_diff($secondWords, $firstWords) === []) {
            return true;
        }

        similar_text($first, $second, $percent);

        return $percent >= self::MIN_PERCENT;
    }

    public static function normalize(?string $name): string
    {
        // Dots and apostrophes join ("S.A.S." is "SAS", "O'NEIL" is "ONEIL"); other marks separate words.
        $name = (string) preg_replace("/[.']+/", '', strtoupper(Str::ascii((string) $name)));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z0-9 ]+/', ' ', $name)));
    }
}
