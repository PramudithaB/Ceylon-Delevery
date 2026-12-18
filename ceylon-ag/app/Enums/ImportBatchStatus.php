<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ImportBatchStatus: string
{
    use HasOptions;

    case Draft = 'draft';                         // file read, rows not yet checked
    case Validated = 'validated';                 // rows checked, waiting for "Save bulk stock"
    case Processing = 'processing';               // units being created (large batches run on the queue)
    case PendingPrint = 'saved_pending_print';    // units saved, labels not printed
    case Printing = 'printing';                   // print dialog opened, waiting for confirmation
    case PrintFailed = 'print_failed';
    case Printed = 'printed_confirmed';           // labels confirmed: units are in the warehouse
    case Cancelled = 'cancelled';
    case Failed = 'failed';                       // processing error; nothing was saved

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Validated => 'Validated',
            self::Processing => 'Processing',
            self::PendingPrint => 'Pending Print',
            self::Printing => 'Printing',
            self::PrintFailed => 'Print Failed',
            self::Printed => 'Printed',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Failed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Validated => 'primary',
            self::Processing, self::Printing => 'info',
            self::PendingPrint => 'warning',
            self::PrintFailed, self::Failed => 'danger',
            self::Printed => 'success',
            self::Cancelled => 'light',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Validated], true);
    }

    public function needsPrinting(): bool
    {
        return in_array($this, [self::PendingPrint, self::Printing, self::PrintFailed], true);
    }
}
