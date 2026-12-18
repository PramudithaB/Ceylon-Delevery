<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentMethod: string
{
    use HasOptions;

    case Cod = 'cod';
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'Cash on Delivery',
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank Transfer',
            self::Online => 'Online Payment',
        };
    }

    /** Money the Delivery Man physically holds until settlement. */
    public function isHeldByDeliveryMan(): bool
    {
        return in_array($this, [self::Cod, self::Cash], true);
    }
}
