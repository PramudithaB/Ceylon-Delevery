<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** How a customer paid the COD for a delivered order parcel (also used for rider settlements). */
enum CollectionMethod: string
{
    use HasOptions;

    case Cash = 'cash';
    case LankaQr = 'lankaqr';
    case BankTransfer = 'bank_transfer';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::LankaQr => 'LankaQR',
            self::BankTransfer => 'Bank Transfer',
            self::Card => 'Online Card Payment',
            self::Other => 'Other',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Cash => 'bi-cash-stack',
            self::LankaQr => 'bi-qr-code',
            self::BankTransfer => 'bi-bank',
            self::Card => 'bi-credit-card',
            self::Other => 'bi-three-dots',
        };
    }

    /**
     * Money the rider physically holds until handing it to the company. LankaQR, bank transfer
     * and card payments go straight to the company's account, so the rider never holds them.
     */
    public function heldByRider(): bool
    {
        return in_array($this, [self::Cash, self::Other], true);
    }

    /**
     * Paid into the company's account: counted as collected only after an Admin checks the
     * payment arrived (choosing the method is not proof of payment). Needs a reference.
     */
    public function needsVerification(): bool
    {
        return ! $this->heldByRider();
    }
}
