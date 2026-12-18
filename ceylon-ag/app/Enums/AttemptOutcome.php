<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttemptOutcome: string
{
    use HasOptions;

    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
