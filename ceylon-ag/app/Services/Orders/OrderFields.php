<?php

namespace App\Services\Orders;

/**
 * The Bulk Order Entry columns, in the order they are pasted from Excel.
 * The API uses the same keys.
 */
final class OrderFields
{
    /** key => [label, required, max length] */
    public const FIELDS = [
        'order_number' => ['Order Number', true, 50],
        'customer_name' => ['Customer Name', true, 150],
        'address' => ['Address', true, 500],
        'description' => ['Order Description', false, 500],
        'phone' => ['Customer First Phone No', true, 20],
        'phone_2' => ['Customer Second Phone No', false, 20],
        'cod_amount' => ['COD Amount', false, 20],
        'city' => ['City', true, 100],
        'remarks' => ['Remarks', false, 500],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::FIELDS);
    }

    public static function label(string $key): string
    {
        return self::FIELDS[$key][0] ?? $key;
    }
}
