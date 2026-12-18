<?php

namespace App\Exceptions;

use App\Enums\ParcelStatus;
use DomainException;

class InvalidParcelTransition extends DomainException
{
    public static function between(ParcelStatus $from, ParcelStatus $to): self
    {
        return new self("A parcel cannot move from \"{$from->label()}\" to \"{$to->label()}\".");
    }
}
