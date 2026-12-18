<?php

namespace App\Services\Stock\Import;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Services\Orders\OrderRowChecker;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Checks every row of a batch and stores the result on the row: parsed values,
 * errors (block saving) and warnings (shown, don't block). Then updates the batch
 * totals and moves it to Validated only when no invalid rows remain.
 *
 * One row is one item: it gets its own Item ID, Waybill ID and barcode when saved.
 * Identical rows are normal (ten bottles of the same product), so they are not duplicates.
 */
class StockRowValidator
{
    public function __construct(private readonly OrderRowChecker $orders) {}

    /** Day-first (Sri Lankan) formats are tried before month-first. */
    private const DATE_FORMATS = ['Y-m-d', 'j/n/Y', 'j-n-Y', 'j.n.Y', 'Y/n/j', 'n/j/Y'];

    public function validate(StockImportBatch $batch): StockImportBatch
    {
        if ($batch->isOrders()) {
            return $this->validateOrders($batch);
        }

        $productsBySku = [];
        $productsByName = [];
        foreach (Product::withTrashed()->get() as $p) {
            if ($p->sku) {
                $productsBySku[mb_strtolower($p->sku)] = $p;
            }
            $productsByName[mb_strtolower($p->name)] = $p;
        }

        $rows = $batch->rows()->whereNotIn('status', [ImportRowStatus::Imported->value])->get();
        DB::transaction(function () use ($rows, $productsBySku, $productsByName): void {
            foreach ($rows as $row) {
                $in = $row->input ?? [];
                $errors = [];
                $warnings = [];
                $parsed = [];

                // Product: SKU wins, the name must agree with it if both are given.
                $sku = $this->str($in['sku'] ?? null);
                $name = $this->str($in['product_name'] ?? null);
                $product = null;

                if ($sku !== null) {
                    $product = $productsBySku[mb_strtolower($sku)] ?? null;
                    if (! $product) {
                        $errors['sku'] = "No product has SKU \"{$sku}\".";
                    } elseif ($name !== null && mb_strtolower($name) !== mb_strtolower($product->name)) {
                        $errors['product_name'] = "SKU {$sku} belongs to {$product->name}, not \"{$name}\".";
                        $product = null;
                    }
                } elseif ($name !== null) {
                    $product = $productsByName[mb_strtolower($name)] ?? null;
                    if (! $product) {
                        $errors['product_name'] = "No product is named \"{$name}\". Add it in Products first.";
                    }
                } else {
                    $errors['product_name'] = 'Product name or SKU is required.';
                }

                if ($product && ($product->trashed() || ! $product->is_active)) {
                    $errors['product_name'] = "{$product->name} is inactive.";
                    $product = null;
                }

                // Received date
                $date = $this->str($in['received_date'] ?? null);
                if ($date === null) {
                    $parsed['received_date'] = LocalTime::date();
                    $warnings['received_date'] = 'No date given: today will be used.';
                } elseif (($d = $this->parseDate($date)) === null) {
                    $errors['received_date'] = "\"{$date}\" is not a date. Use YYYY-MM-DD.";
                } elseif ($d->toDateString() > LocalTime::date()) {
                    $errors['received_date'] = 'Received date is in the future.';
                } else {
                    $parsed['received_date'] = $d->toDateString();
                }

                // Text lengths
                foreach (['variant' => 100, 'batch_number' => 100, 'reference_number' => 100, 'notes' => 1000] as $field => $max) {
                    $value = $this->str($in[$field] ?? null);
                    if ($value !== null && mb_strlen($value) > $max) {
                        $errors[$field] = ImportFields::label($field)." is longer than {$max} characters.";
                    }
                    $parsed[$field] = $value;
                }

                $status = match (true) {
                    $row->status === ImportRowStatus::Excluded => ImportRowStatus::Excluded,
                    $errors !== [] => ImportRowStatus::Invalid,
                    default => ImportRowStatus::Valid,
                };

                $row->fill([
                    'product_id' => $product?->id,
                    'product_name' => $product?->name ?? $name,
                    'sku' => $product?->sku ?? $sku,
                    'variant' => $parsed['variant'],
                    'batch_number' => $parsed['batch_number'],
                    'reference_number' => $parsed['reference_number'],
                    'received_date' => $parsed['received_date'] ?? null,
                    'notes' => $parsed['notes'],
                    'errors' => $errors ?: null,
                    'warnings' => $warnings ?: null,
                    'duplicate_of_row' => null,
                    'status' => $status,
                ]);

                if ($row->isDirty()) {
                    $row->save();
                }
            }
        });

        return $this->refreshTotals($batch);
    }

    /** Order rows: the same checks as Bulk Order Entry and the order API (OrderRowChecker). */
    private function validateOrders(StockImportBatch $batch): StockImportBatch
    {
        $rows = $batch->rows()->whereNotIn('status', [ImportRowStatus::Imported->value])->get()->keyBy(fn ($r) => $r->row_number - 1);
        $checked = $this->orders->check($rows->map(fn ($r) => $r->input ?? [])->all());

        DB::transaction(function () use ($rows, $checked): void {
            foreach ($rows as $key => $row) {
                $result = $checked[$key];
                $row->fill([
                    'details' => $result['values'],
                    'reference_number' => $result['values']['order_number'],
                    'errors' => $result['errors'] ?: null,
                    'warnings' => $result['warnings'] ?: null,
                    'status' => match (true) {
                        $row->status === ImportRowStatus::Excluded => ImportRowStatus::Excluded,
                        $result['errors'] !== [] => ImportRowStatus::Invalid,
                        default => ImportRowStatus::Valid,
                    },
                ]);

                if ($row->isDirty()) {
                    $row->save();
                }
            }
        });

        return $this->refreshTotals($batch);
    }

    public function refreshTotals(StockImportBatch $batch): StockImportBatch
    {
        $counts = $batch->rows()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $valid = (int) ($counts[ImportRowStatus::Valid->value] ?? 0);
        $invalid = (int) ($counts[ImportRowStatus::Invalid->value] ?? 0);

        $batch->fill([
            'total_rows' => (int) $counts->sum(),
            'valid_rows' => $valid,
            'invalid_rows' => $invalid,
            'excluded_rows' => (int) ($counts[ImportRowStatus::Excluded->value] ?? 0),
            'total_units' => $valid, // one item (and one label) per valid row
        ]);

        if ($batch->status->isEditable()) {
            $tooMany = $valid > config('stock.max_rows');
            $batch->status = ($invalid === 0 && $valid > 0 && ! $tooMany) ? ImportBatchStatus::Validated : ImportBatchStatus::Draft;
            $batch->error_message = $tooMany ? 'This upload has '.number_format($valid).' items; the limit is '.number_format(config('stock.max_rows')).'. Split the file.' : null;
        }

        $batch->save();

        return $batch;
    }

    private function parseDate(string $value): ?Carbon
    {
        // Excel serial dates (e.g. 46005) from cells stored as numbers.
        if (preg_match('/^\d{5}$/', $value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->startOfDay();
        }

        foreach (self::DATE_FORMATS as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }

            // Reject roll-overs such as 31/02/2026 becoming 3 March.
            $problems = Carbon::getLastErrors();
            if ($d && ! ($problems && ($problems['warning_count'] || $problems['error_count']))) {
                return $d;
            }
        }

        return null;
    }

    private function str(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : null;

        return $value === '' ? null : $value;
    }
}
