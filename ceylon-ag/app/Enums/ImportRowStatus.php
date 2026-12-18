<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ImportRowStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Excluded = 'excluded';
    case Imported = 'imported';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Valid => 'success',
            self::Invalid => 'danger',
            self::Excluded => 'light',
            self::Imported => 'primary',
        };
    }
}
