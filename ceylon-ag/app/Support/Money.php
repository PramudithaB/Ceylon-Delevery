<?php

namespace App\Support;

/**
 * Money is stored as DECIMAL(12,2) and handled in whole cents in PHP,
 * so totals never pick up floating-point rounding errors.
 */
final class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        $amount = is_string($amount) ? trim($amount) : number_format((float) $amount, 2, '.', '');
        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-+'), 2), 2, '0');
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);
        $cents = ((int) $whole) * 100 + (int) $fraction;

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Display format, e.g. "Rs 1,890.00". */
    public static function format(string|int|float|null $amount): string
    {
        return 'Rs '.number_format(self::toCents($amount) / 100, 2);
    }
}
