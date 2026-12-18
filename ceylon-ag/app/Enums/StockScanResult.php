<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum StockScanResult: string
{
    use HasOptions;

    case Ok = 'ok';
    case NotFound = 'not_found';
    case NotPrinted = 'not_printed';
    case Duplicate = 'duplicate';
    case InvalidStatus = 'invalid_status';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::NotFound => 'Not found',
            self::NotPrinted => 'Label not printed',
            self::Duplicate => 'Already scanned',
            self::InvalidStatus => 'Wrong status',
        };
    }
}
