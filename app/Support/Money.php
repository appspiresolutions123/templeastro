<?php

namespace App\Support;

/**
 * Money helpers. Amounts are always integer minor units (paise for INR).
 */
class Money
{
    /**
     * Format minor units for display, e.g. 250000 → ₹2,500.
     */
    public static function format(int $minor, string $currency = 'INR'): string
    {
        $symbol = $currency === 'INR' ? '₹' : $currency.' ';
        $major = $minor / 100;
        $decimals = $minor % 100 === 0 ? 0 : 2;

        if ($currency === 'INR') {
            return $symbol.static::indianGrouping($major, $decimals);
        }

        return $symbol.number_format($major, $decimals);
    }

    /**
     * Indian digit grouping (12,34,567).
     */
    private static function indianGrouping(float $amount, int $decimals): string
    {
        $fixed = number_format($amount, $decimals, '.', '');
        [$whole, $fraction] = array_pad(explode('.', $fixed), 2, null);

        $lastThree = substr($whole, -3);
        $rest = substr($whole, 0, -3);

        if ($rest !== '' && $rest !== false) {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest.','.$lastThree;
        }

        return $fraction !== null ? $whole.'.'.$fraction : $whole;
    }
}
