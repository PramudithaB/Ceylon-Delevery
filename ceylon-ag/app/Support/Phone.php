<?php

namespace App\Support;

/**
 * Sri Lankan phone numbers are stored in one format (0XXXXXXXXX) so a customer is
 * found the same way whether the number was typed as "077 123 4567" or "+94771234567".
 */
final class Phone
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (str_starts_with($digits, '94') && strlen($digits) === 11) {
            $digits = '0'.substr($digits, 2);
        } elseif (strlen($digits) === 9 && $digits[0] !== '0') {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public static function isValid(?string $phone): bool
    {
        return (bool) preg_match('/^0\d{9}$/', (string) self::normalize($phone));
    }

    /** For tel: links. */
    public static function international(?string $phone): ?string
    {
        $local = self::normalize($phone);

        return $local && self::isValid($local) ? '+94'.substr($local, 1) : $local;
    }
}
