<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AssignmentStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Delivered = 'delivered';
    case Returned = 'returned';
    case Reassigned = 'reassigned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
