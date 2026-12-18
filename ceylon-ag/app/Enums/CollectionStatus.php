<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CollectionStatus: string
{
    use HasOptions;

    case Collected = 'collected';                     // cash / other: the rider has the money
    case PendingVerification = 'pending_verification'; // LankaQR, bank, card: waiting for an Admin to confirm it arrived
    case Verified = 'verified';                       // confirmed in the company's account
    case Rejected = 'rejected';                       // the payment was not found: not collected
    case Voided = 'voided';                           // recorded by mistake: cancelled by an Admin

    public function label(): string
    {
        return match ($this) {
            self::Collected => 'Collected (with rider)',
            self::PendingVerification => 'Awaiting verification',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
            self::Voided => 'Voided',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Collected => 'success',
            self::PendingVerification => 'warning',
            self::Verified => 'success',
            self::Rejected => 'danger',
            self::Voided => 'secondary',
        };
    }

    /** Counts as money actually collected from the customer. */
    public function counts(): bool
    {
        return in_array($this, [self::Collected, self::Verified], true);
    }

    /** @return list<string> */
    public static function countingValues(): array
    {
        return [self::Collected->value, self::Verified->value];
    }
}
