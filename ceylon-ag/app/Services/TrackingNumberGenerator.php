<?php

namespace App\Services;

use App\Models\Parcel;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Tracking numbers look like CAG2612140001: prefix, date (yymmdd), daily sequence.
 * They contain only A–Z and 0–9, so they encode cleanly as Code 128 barcodes.
 */
class TrackingNumberGenerator
{
    public const PREFIX = 'CAG';

    public function __construct(private readonly SequenceGenerator $sequences) {}

    public function generate(?Carbon $date = null): string
    {
        $date ??= now();
        $day = LocalTime::dayCode($date, 'ymd'); // Sri Lanka date

        // The sequence is gap-free and locked, so a clash should never happen; the
        // check is a guard against numbers entered by hand or imported.
        for ($try = 0; $try < 5; $try++) {
            $number = self::PREFIX.$day.str_pad((string) $this->sequences->next('parcel:'.$day), 4, '0', STR_PAD_LEFT);

            if (! Parcel::withTrashed()->where('tracking_number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('Could not generate a unique tracking number.');
    }
}
