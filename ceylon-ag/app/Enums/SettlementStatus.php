<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SettlementStatus: string
{
    use HasOptions;

    case Submitted = 'submitted';
    case Verified = 'verified';
    case Settled = 'settled';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::Verified => 'info',
            self::Settled => 'success',
            self::Rejected => 'danger',
        };
    }
}
