<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ImportSource: string
{
    use HasOptions;

    case Csv = 'csv';
    case Excel = 'xlsx';
    case Manual = 'manual';
    case Api = 'api';
    case Paste = 'paste';

    public function label(): string
    {
        return match ($this) {
            self::Csv => 'CSV',
            self::Excel => 'Excel',
            self::Manual => 'Manual entry',
            self::Api => 'API',
            self::Paste => 'Bulk Order Entry',
        };
    }
}
