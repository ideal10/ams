<?php

if (! function_exists('str_censor')) {
    /**
     * Censor a string by replacing characters with asterisks.
     *
     * @param string $string The string to censor.
     * @param int $uncensored The number of characters to leave uncensored at the start or end.
     * @return string The censored string.
     */
    function str_censor(string $string, int $uncensored = 2): string
    {
        if ($uncensored > strlen($string)) {
            return $string;
        }

        $first_part = '';
        $second_part = '';

        if ($uncensored > 0) {
            $first_part = mb_substr($string, 0, $uncensored);
            $second_part = mb_substr($string, $uncensored);

            $second_part = preg_replace('/./', '*', $second_part);
        } else {
            $second_part = mb_substr($string, $uncensored);
            $first_part = mb_substr($string, 0, strlen($string) - $uncensored);

            $first_part = preg_replace('/./', '*', $first_part);
        }

        return $first_part . $second_part;
    }
}

if (! function_exists('currency_round')) {
    /**
     * Round a currency value to the nearest whole number using business
     * defined rules.
     *
     * @param float $value The currency value to round.
     * @return float The rounded currency value.
     */
    function currency_round(float $value): float
    {
        return ceil($value);
    }
}
