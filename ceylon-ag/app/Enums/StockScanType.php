<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum StockScanType: string
{
    use HasOptions;

    case Receive = 'receive';
    case Verify = 'verify';
    case Allocate = 'allocate';
    case Dispatch = 'dispatch';
    case Return = 'return';
    case Lookup = 'lookup';
    case Ship = 'ship';
    case Reschedule = 'reschedule';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
