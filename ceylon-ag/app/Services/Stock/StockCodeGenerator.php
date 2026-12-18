<?php

namespace App\Services\Stock;

use App\Services\SequenceGenerator;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Permanent identifiers. Every uploaded record (one item) gets all three of its own:
 *
 *   Batch       BATCH-20261214-0001   one per upload (daily sequence)
 *   Item ID     ITEM-000001           one per item (never resets)
 *   Waybill ID  WAY-20261214-000001   one per item (daily sequence)
 *   Barcode     ITM00000018           Code 128 value: ITM + 7-digit item number + check digit
 *
 * Numbers come from row-locked sequences and the columns have unique constraints,
 * so an identifier can never be issued twice.
 */
class StockCodeGenerator
{
    public const BARCODE_PREFIX = 'ITM';

    public const ITEM_PREFIX = 'ITEM-';

    public function __construct(private readonly SequenceGenerator $sequences) {}

    public function batchCode(?Carbon $date = null): string
    {
        $day = LocalTime::dayCode($date); // Sri Lanka date

        return 'BATCH-'.$day.'-'.str_pad((string) $this->sequences->next("stock_batch:{$day}"), 4, '0', STR_PAD_LEFT);
    }

    public function printJobCode(?Carbon $date = null): string
    {
        $day = LocalTime::dayCode($date); // Sri Lanka date

        return 'PRINT-'.$day.'-'.str_pad((string) $this->sequences->next("stock_print:{$day}"), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Identifiers for $count new units, reserved together.
     *
     * @return list<array{unit_code:string, waybill_code:string, barcode:string}>
     */
    public function unitIdentifiers(int $count, ?Carbon $date = null): array
    {
        $day = LocalTime::dayCode($date); // Sri Lanka date

        [$firstUnit, $firstWaybill] = DB::transaction(fn () => [
            $this->sequences->reserve('stock_unit', $count),
            $this->sequences->reserve("stock_waybill:{$day}", $count),
        ]);

        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $unit = $firstUnit + $i;
            $codes[] = [
                'unit_code' => self::ITEM_PREFIX.str_pad((string) $unit, 6, '0', STR_PAD_LEFT),
                'waybill_code' => 'WAY-'.$day.'-'.str_pad((string) ($firstWaybill + $i), 6, '0', STR_PAD_LEFT),
                'barcode' => self::barcodeFor($unit),
            ];
        }

        return $codes;
    }

    /**
     * Move the unit and waybill counters past the highest identifiers already in
     * stock_units. Returns true if a counter had fallen behind.
     */
    public function resyncSequences(?Carbon $date = null): bool
    {
        $day = LocalTime::dayCode($date); // Sri Lanka date

        $maxUnit = DB::table('stock_units')->orderByRaw('LENGTH(unit_code) DESC')->orderByDesc('unit_code')->value('unit_code');
        $maxWaybill = DB::table('stock_units')->where('waybill_code', 'like', "WAY-{$day}-%")
            ->orderByRaw('LENGTH(waybill_code) DESC')->orderByDesc('waybill_code')->value('waybill_code');

        $unitNumber = $maxUnit ? (int) substr($maxUnit, strlen(self::ITEM_PREFIX)) : 0;
        $waybillNumber = $maxWaybill ? (int) substr($maxWaybill, strlen("WAY-{$day}-")) : 0;

        $behind = $this->sequences->current('stock_unit') < $unitNumber
            || $this->sequences->current("stock_waybill:{$day}") < $waybillNumber;

        $this->sequences->ensureAtLeast('stock_unit', $unitNumber);
        $this->sequences->ensureAtLeast("stock_waybill:{$day}", $waybillNumber);

        return $behind;
    }

    public static function barcodeFor(int $unitNumber): string
    {
        $digits = str_pad((string) $unitNumber, 7, '0', STR_PAD_LEFT);

        return self::BARCODE_PREFIX.$digits.self::checkDigit($digits);
    }

    /** True for a well-formed item barcode whose check digit matches (catches most misreads and typos). */
    public static function isValidBarcode(string $code): bool
    {
        if (! preg_match('/^'.self::BARCODE_PREFIX.'(\d{7,})(\d)$/', strtoupper(trim($code)), $m)) {
            return false;
        }

        return self::checkDigit($m[1]) === $m[2];
    }

    /** True when the code is shaped like an item barcode (prefix + digits), valid or not. */
    public static function looksLikeBarcode(string $code): bool
    {
        return (bool) preg_match('/^'.self::BARCODE_PREFIX.'\d+$/', strtoupper(trim($code)));
    }

    /** Luhn (mod 10) check digit. */
    public static function checkDigit(string $digits): string
    {
        $sum = 0;
        $double = true;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }
}
