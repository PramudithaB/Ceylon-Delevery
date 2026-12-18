<?php

namespace App\Support;

final class Csv
{
    /** Stop spreadsheet apps treating a cell as a formula (CSV injection). */
    public static function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }
}
