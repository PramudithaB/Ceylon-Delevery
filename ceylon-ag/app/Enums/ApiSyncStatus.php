<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ApiSyncStatus: string
{
    use HasOptions;

    case Received = 'received';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case PartiallyFailed = 'partially_failed';
    case Failed = 'failed';
    case Rejected = 'rejected';   // authentication or validation failed; nothing processed

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::Succeeded => 'success',
            self::Received, self::Processing => 'info',
            self::PartiallyFailed => 'warning',
            self::Failed, self::Rejected => 'danger',
        };
    }
}
