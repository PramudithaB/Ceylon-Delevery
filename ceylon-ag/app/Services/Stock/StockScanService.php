<?php

namespace App\Services\Stock;

use App\Enums\StockScanResult;
use App\Enums\StockScanType;
use App\Enums\StockUnitStatus;
use App\Models\Parcel;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Warehouse scanning. Every scan is stored in stock_scans (append-only), including
 * unknown and misread codes, so stock checks can be audited.
 *
 *   verify   look a bottle up; says whether it is really in the warehouse
 *   receive  Printed → In Warehouse (used when receiving is done by scanning)
 */
class StockScanService
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** @return array{result:StockScanResult, message:string, unit:?StockUnit} */
    public function scan(string $rawCode, StockScanType $type, User $by): array
    {
        $code = mb_substr(strtoupper(trim($rawCode)), 0, 64);

        return DB::transaction(function () use ($code, $type, $by) {
            $unit = StockUnit::findByCode($code);
            $unit = $unit ? StockUnit::whereKey($unit->id)->lockForUpdate()->with('product:id,name,size')->first() : null;
            $statusAtScan = $unit?->status;

            [$result, $message] = match (true) {
                $unit === null => [StockScanResult::NotFound, $this->notFoundMessage($code)],
                $statusAtScan->isUnprinted() => [StockScanResult::NotPrinted, "{$unit->unit_code}'s label was never confirmed as printed. It is not in the warehouse yet: finish printing on its batch first."],
                $type === StockScanType::Receive => $this->receive($unit, $by),
                default => $this->verify($unit),
            };

            StockScan::create([
                'stock_unit_id' => $unit?->id,
                'scanned_code' => $code,
                'user_id' => $by->id,
                'scan_type' => $type,
                'result' => $result,
                'status_at_scan' => $statusAtScan?->value,
                'notes' => mb_substr($message, 0, 255),
                'scanned_at' => now(),
            ]);

            return ['result' => $result, 'message' => $message, 'unit' => $unit?->refresh()];
        });
    }

    private function receive(StockUnit $unit, User $by): array
    {
        if ($unit->status === StockUnitStatus::PrintedConfirmed) {
            $this->ledger->transition([$unit->id], StockUnitStatus::InWarehouse, $by, ['source' => 'scan', 'notes' => 'Received by scan']);

            return [StockScanResult::Ok, "{$unit->unit_code} received into the warehouse."];
        }

        if (in_array($unit->status, StockUnitStatus::warehouseVisible(), true)) {
            return [StockScanResult::Duplicate, "{$unit->unit_code} is already {$unit->status->label()}."];
        }

        return [StockScanResult::InvalidStatus, "{$unit->unit_code} is {$unit->status->label()} and can't be received."];
    }

    private function verify(StockUnit $unit): array
    {
        return $unit->status->isWarehouseVisible()
            ? [StockScanResult::Ok, "{$unit->unit_code} · {$unit->title()} · {$unit->status->label()}"]
            : [StockScanResult::InvalidStatus, "{$unit->unit_code} is {$unit->status->label()}: it should not be on the shelf."];
    }

    private function notFoundMessage(string $code): string
    {
        if (StockCodeGenerator::looksLikeBarcode($code) && ! StockCodeGenerator::isValidBarcode($code)) {
            return "{$code} didn't read correctly (check digit). Scan it again.";
        }

        if (Parcel::findByCode($code)) {
            return "{$code} is a parcel label, not a bottle.";
        }

        return "No bottle has the code {$code}.";
    }
}
