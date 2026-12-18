<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PrintJobStatus: string
{
    use HasOptions;

    case Printing = 'printing';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Printing => 'info',
            self::Confirmed => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'secondary',
        };
    }
}
