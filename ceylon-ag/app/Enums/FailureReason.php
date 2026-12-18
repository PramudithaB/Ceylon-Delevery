<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum FailureReason: string
{
    use HasOptions;

    case CustomerNotAvailable = 'customer_not_available';
    case CustomerRefused = 'customer_refused';
    case IncorrectAddress = 'incorrect_address';
    case PhoneNotAnswering = 'phone_not_answering';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CustomerNotAvailable => 'Customer Not Available',
            self::CustomerRefused => 'Customer Refused',
            self::IncorrectAddress => 'Incorrect Address',
            self::PhoneNotAnswering => 'Customer Phone Not Answering',
            self::Other => 'Other',
        };
    }
}
