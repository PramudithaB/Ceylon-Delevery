<?php

namespace App\Exceptions;

use App\Enums\StockUnitStatus;
use DomainException;

class InvalidStockTransition extends DomainException
{
    /** @var list<string> the units that could not move, e.g. "ITEM-000001 (Returned)" */
    public array $units = [];

    /** @param  list<string>  $unitCodes */
    public static function for(array $unitCodes, StockUnitStatus $to): self
    {
        $shown = implode(', ', array_slice($unitCodes, 0, 5)).(count($unitCodes) > 5 ? ' and '.(count($unitCodes) - 5).' more' : '');

        $e = new self(count($unitCodes)." unit(s) cannot move to \"{$to->label()}\": {$shown}.");
        $e->units = array_values($unitCodes);

        return $e;
    }
}
