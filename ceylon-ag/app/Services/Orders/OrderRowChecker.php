<?php

namespace App\Services\Orders;

use App\Enums\StockUnitStatus;
use App\Models\StockUnit;
use App\Support\SriLankaCities;

/**
 * Checks order rows, the same way for Bulk Order Entry and the order API.
 *
 * Returns, per row: the cleaned values, errors (block saving) and warnings (shown only).
 * Nothing is dropped or reordered: the result has the same keys as the input.
 *
 * - Required: Order Number, Customer Name, Address, First Phone No, City.
 * - Order Number must be unique: within the rows, and against every order already registered.
 * - Phones: Sri Lankan numbers, stored as 0XXXXXXXXX. Excel's lost leading zero and +94 are fixed.
 * - COD Amount: optional, rupees, up to 2 decimals ("Rs. 1,500.00" is fine). Empty = 0.
 * - City: free text; a listed town is written in its listed spelling, an unlisted one is a warning.
 */
class OrderRowChecker
{
    public function __construct(private readonly CityMatcher $cities) {}

    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     * @return array<array-key, array{values: array<string, mixed>, errors: array<string, string>, warnings: array<string, string>}>
     */
    public function check(array $rows): array
    {
        $out = [];
        $seen = []; // order number (lower case) => first row key

        foreach ($rows as $key => $row) {
            $out[$key] = $this->checkOne(is_array($row) ? $row : []);

            $number = $out[$key]['values']['order_number'];
            if ($number !== null) {
                $n = mb_strtolower($number);
                if (isset($seen[$n])) {
                    $out[$key]['errors']['order_number'] = 'Order Number '.$number.' is also on row '.$this->rowLabel($seen[$n]).'.';
                } else {
                    $seen[$n] = $key;
                }
            }
        }

        $this->checkAlreadyRegistered($out);

        return $out;
    }

    /** True when the row has nothing typed in it (it is then not an order and is left out). */
    public static function isBlank(array $row): bool
    {
        foreach (OrderFields::keys() as $field) {
            if (self::str($row[$field] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    // Internals

    private function checkOne(array $row): array
    {
        $errors = [];
        $warnings = [];
        $v = [];

        foreach (OrderFields::FIELDS as $field => [$label, $required, $max]) {
            $value = self::str($row[$field] ?? null);
            if ($value !== null) {
                $value = preg_replace('/\s+/u', ' ', $value); // pasted cells may hold line breaks
            }
            if ($value === null && $required) {
                $errors[$field] = "{$label} is required.";
            } elseif ($value !== null && mb_strlen($value) > $max && ! in_array($field, ['phone', 'phone_2', 'cod_amount'], true)) {
                $errors[$field] = "{$label} is longer than {$max} characters.";
            }
            $v[$field] = $value;
        }

        foreach (['phone' => 'Customer First Phone No', 'phone_2' => 'Customer Second Phone No'] as $field => $label) {
            if ($v[$field] !== null) {
                $phone = $this->phone($v[$field]);
                if ($phone === null) {
                    $errors[$field] = "{$label} \"{$v[$field]}\" is not a Sri Lankan phone number (10 digits, e.g. 0771234567).";
                } else {
                    $v[$field] = $phone;
                }
            }
        }
        if ($v['phone'] !== null && $v['phone'] === $v['phone_2'] && ! isset($errors['phone_2'])) {
            $warnings['phone_2'] = 'Second phone is the same as the first.';
        }

        if ($v['cod_amount'] === null) {
            $v['cod_amount'] = '0.00';
        } else {
            $amount = $this->money($v['cod_amount']);
            if ($amount === null) {
                $errors['cod_amount'] = "COD Amount \"{$v['cod_amount']}\" is not an amount. Use numbers like 1500 or 1500.50.";
            } else {
                $v['cod_amount'] = $amount;
            }
        }

        if ($v['city'] !== null) {
            if ($listed = SriLankaCities::canonical($v['city'])) {
                $v['city'] = $listed;
            } else {
                $warnings['city'] = "\"{$v['city']}\" is not in the city list. Check the spelling.";
            }
        }

        if ($v['order_number'] !== null && ! preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-\/_.# ]*$/u', $v['order_number'])) {
            $errors['order_number'] = 'Order Number can only use letters, numbers, spaces and - / _ . #';
        }

        return ['values' => $v, 'errors' => $errors, 'warnings' => $warnings, 'suggested_city' => $v['city'] === null ? $this->cities->match($v['address'])['city'] : null];
    }

    private function checkAlreadyRegistered(array &$out): void
    {
        $numbers = array_values(array_filter(array_map(fn ($r) => $r['values']['order_number'], $out)));
        if ($numbers === []) {
            return;
        }

        $existing = [];
        foreach (array_chunk(array_unique($numbers), 500) as $chunk) {
            StockUnit::whereIn('order_number', $chunk)
                ->where('status', '!=', StockUnitStatus::Cancelled->value)
                ->with('batch:id,batch_code')
                ->get(['id', 'order_number', 'unit_code', 'stock_import_batch_id'])
                ->each(function ($u) use (&$existing) {
                    $existing[mb_strtolower($u->order_number)] = $u;
                });
        }

        foreach ($out as &$row) {
            $n = $row['values']['order_number'];
            if ($n !== null && ($unit = $existing[mb_strtolower($n)] ?? null) && ! isset($row['errors']['order_number'])) {
                $row['errors']['order_number'] = "Order Number {$n} is already registered as {$unit->unit_code} ({$unit->batch?->batch_code}).";
            }
        }
    }

    /** 0XXXXXXXXX, or null when it is not a Sri Lankan number. */
    private function phone(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value);

        if (str_starts_with($digits, '0094')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '94') && strlen($digits) === 11) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 9 && $digits[0] !== '0') {
            $digits = '0'.$digits; // Excel drops the leading zero of 0771234567
        }

        return preg_match('/^0[1-9]\d{8}$/', $digits) ? $digits : null;
    }

    /** "Rs. 1,500.5" → "1500.50"; null when it is not a non-negative amount with up to 2 decimals. */
    private function money(string $value): ?string
    {
        $clean = preg_replace('/^(rs\.?|lkr|රු\.?)\s*/iu', '', trim($value));
        $clean = str_replace([',', ' '], '', $clean);

        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $clean)) {
            return null;
        }

        [$whole, $cents] = explode('.', $clean.'.');

        return (ltrim($whole, '0') ?: '0').'.'.str_pad($cents, 2, '0'); // string maths: no float rounding
    }

    private function rowLabel(int|string $key): string
    {
        return is_int($key) ? (string) ($key + 1) : $key;
    }

    private static function str(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : null;

        return $value === '' ? null : $value;
    }
}
