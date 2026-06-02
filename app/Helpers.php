<?php

if (! function_exists('str_censor')) {
    /**
     * Censor a string by replacing characters with asterisks.
     *
     * @param  string  $string  The string to censor.
     * @param  bool  $words  Whether to censor the whole string or individual words.
     * @param  int  $uncensored  The number of characters to leave uncensored at the start or end.
     * @return string The censored string.
     */
    function str_censor(string $string, bool $words = true, int $uncensored = 3): string
    {
        if ($words) {
            $pieces = explode(' ', $string);
        } else {
            $pieces = [$string];
        }

        $result = [];

        foreach ($pieces as $piece) {
            if ($uncensored >= strlen($piece)) {
                $result[] = $piece;

                continue;
            }

            $first_part = '';
            $second_part = '';

            if ($uncensored > 0) {
                $first_part = mb_substr($piece, 0, $uncensored);
                $second_part = mb_substr($piece, $uncensored);

                $second_part = preg_replace('/./', '*', $second_part);
            } else {
                $second_part = mb_substr($piece, $uncensored);
                $first_part = mb_substr($piece, 0, strlen($piece) + $uncensored);

                $first_part = preg_replace('/./', '*', $first_part);
            }

            $result[] = $first_part.$second_part;
        }

        return implode(' ', $result);
    }
}

if (! function_exists('currency_round')) {
    /**
     * Round a currency value to the nearest whole number using business
     * defined rules.
     *
     * @param  float  $value  The currency value to round.
     * @return float The rounded currency value.
     */
    function currency_round(float $value): float
    {
        return ceil($value);
    }
}
