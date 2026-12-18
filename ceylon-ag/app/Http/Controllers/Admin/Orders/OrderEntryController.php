<?php

namespace App\Http\Controllers\Admin\Orders;

use App\Http\Controllers\Controller;
use App\Models\StockImportBatch;
use App\Services\Orders\CityMatcher;
use App\Services\Orders\OrderEntryService;
use App\Services\Orders\OrderFields;
use App\Services\Orders\OrderRowChecker;
use App\Support\SriLankaCities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bulk Order Entry: paste orders copied from Excel (Ctrl+C, Ctrl+V), check them,
 * save them all at once, then print their labels. No file upload.
 */
class OrderEntryController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', StockImportBatch::class);

        return view('admin.orders.entry', [
            'fields' => OrderFields::FIELDS,
            'cities' => SriLankaCities::names(),
            'config' => [
                'fields' => collect(OrderFields::FIELDS)->map(fn ($f, $key) => ['key' => $key, 'label' => $f[0], 'required' => $f[1]])->values(),
                'cities' => SriLankaCities::names(),
            ],
            'maxRows' => $this->maxRows(),
            'partRows' => (int) config('stock.order_part_rows'),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    /** City suggestions for addresses: {key: address} → {key: {city, district, candidates}}. */
    public function cities(Request $request, CityMatcher $matcher): JsonResponse
    {
        $this->authorize('create', StockImportBatch::class);

        $data = $request->validate([
            'addresses' => ['required', 'array', 'max:'.config('stock.order_part_rows')],
            'addresses.*' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json(['matches' => $matcher->matchMany($data['addresses'])]);
    }

    /**
     * Check rows without saving. The page sends only rows changed since their last check,
     * keyed by their row on screen (at most order_part_rows per request); each comes back
     * with its errors, warnings and cleaned values. Blank rows come back null.
     */
    public function check(Request $request, OrderRowChecker $checker): JsonResponse
    {
        $this->authorize('create', StockImportBatch::class);
        $rows = $this->rows($request, (int) config('stock.order_part_rows'));

        $orders = array_filter($rows, fn ($row) => ! OrderRowChecker::isBlank($row));
        $results = array_map(fn () => null, $rows);
        foreach ($checker->check($orders) as $i => $result) {
            $results[$i] = $result;
        }

        return response()->json(['rows' => (object) $results]);
    }

    /**
     * One part of a big save. Parts wait (for two hours, under this user and page key)
     * until "store" saves all of them together, so nothing is saved until every part arrived.
     */
    public function part(Request $request): JsonResponse
    {
        $this->authorize('create', StockImportBatch::class);

        $data = $request->validate([
            'key' => ['required', 'uuid'],
            'part' => ['required', 'integer', 'min:0', 'max:'.($this->maxParts() - 1)],
        ]);
        $rows = $this->rows($request, (int) config('stock.order_part_rows'));

        Cache::put($this->partKey($request, $data['key'], (int) $data['part']), $rows, now()->addHours(2));

        return response()->json(['part' => (int) $data['part'], 'rows' => count($rows)]);
    }

    /**
     * Save every order at once: the rows in this request, or the parts sent before it.
     * All or nothing; errors come back against the rows as the Admin sees them.
     */
    public function store(Request $request, OrderEntryService $entry): JsonResponse
    {
        $this->authorize('create', StockImportBatch::class);

        $data = $request->validate([
            'key' => ['required', 'uuid'],
            'parts' => ['nullable', 'integer', 'min:1', 'max:'.$this->maxParts()],
            'kept' => ['nullable', 'integer', 'min:0'],
        ]);
        // Saved already (a resend or double click): OrderEntryService returns the first result.
        $alreadySaved = StockImportBatch::where('idempotency_key', $data['key'])->exists();
        $rows = match (true) {
            $alreadySaved => [],
            isset($data['parts']) => $this->collectParts($request, $data['key'], (int) $data['parts']),
            default => $this->rows($request, (int) config('stock.order_part_rows')),
        };
        ksort($rows);

        $orders = [];
        $index = []; // order position => row on screen
        foreach ($rows as $i => $row) {
            if (! OrderRowChecker::isBlank($row)) {
                $orders[] = $row;
                $index[] = (int) $i;
            }
        }

        if ($orders === [] && ! $alreadySaved) {
            throw ValidationException::withMessages(['rows' => 'Paste or type at least one order first.']);
        }
        if (count($orders) > $this->maxRows()) {
            throw ValidationException::withMessages(['rows' => 'At most '.number_format($this->maxRows()).' orders can be saved at once.']);
        }

        try {
            [$batch, $job, $replayed] = $entry->save($orders, $data['key'], $request->user());
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                $errors[preg_replace_callback('/^rows\.(\d+)\./', fn ($m) => 'rows.'.$index[(int) $m[1]].'.', $field)] = $messages;
            }

            throw ValidationException::withMessages($errors);
        } finally {
            $this->forgetParts($request, $data['key'], (int) ($data['parts'] ?? 0));
        }

        $count = $batch->units_created;
        $redirect = $job ? route('admin.stock-print-jobs.show', $job) : route('admin.stock-imports.show', $batch);
        $kept = (int) ($data['kept'] ?? 0);

        if (! $replayed) {
            $sheets = (int) ceil($count / max(1, (int) config('stock.max_labels_per_job')));
            session()->flash('status', number_format($count)." orders saved as {$batch->batch_code}. Print the labels"
                .($sheets > 1 ? " ({$sheets} sheets, the next one opens as you confirm each)" : '')
                .', then confirm the print to put them In Warehouse.'
                .($kept ? ' '.number_format($kept).' '.Str::plural('order', $kept).' with errors were not saved: they are waiting on Bulk Order Entry.' : ''));
        }

        return response()->json([
            'message' => number_format($count).' orders saved.',
            'batch_code' => $batch->batch_code,
            'orders' => $count,
            'redirect' => $redirect,
            'replayed' => $replayed,
        ], $replayed ? 200 : 201);
    }

    // Internals

    /**
     * Rows keyed by their row on screen (a JSON list or object), only the known columns.
     *
     * @return array<int, array<string, ?string>>
     */
    private function rows(Request $request, int $max): array
    {
        $rules = ['rows' => ['required', 'array', 'max:'.$max], 'rows.*' => ['array']];
        foreach (OrderFields::keys() as $field) {
            $rules["rows.*.{$field}"] = ['nullable', 'string', 'max:2000'];
        }

        $data = $request->validate($rules, ['rows.max' => 'Send at most :max rows at a time.']);

        $rows = [];
        foreach ($data['rows'] as $i => $row) {
            if (! is_int($i) && ! ctype_digit((string) $i)) {
                throw ValidationException::withMessages(['rows' => 'Rows must be numbered.']);
            }
            if ((int) $i >= $this->maxRows() * 2) {
                throw ValidationException::withMessages(['rows' => 'Row number out of range.']);
            }
            $rows[(int) $i] = array_intersect_key($row, array_flip(OrderFields::keys()));
        }

        return $rows;
    }

    /** @return array<int, array<string, ?string>> */
    private function collectParts(Request $request, string $key, int $parts): array
    {
        $rows = [];
        for ($p = 0; $p < $parts; $p++) {
            $part = Cache::get($this->partKey($request, $key, $p));
            if (! is_array($part)) {
                throw ValidationException::withMessages(['rows' => 'Part of the orders did not arrive. Nothing was saved: save again.']);
            }
            $rows += $part;
        }

        return $rows;
    }

    private function forgetParts(Request $request, string $key, int $parts): void
    {
        for ($p = 0; $p < $parts; $p++) {
            Cache::forget($this->partKey($request, $key, $p));
        }
    }

    private function partKey(Request $request, string $key, int $part): string
    {
        return "order-entry:{$request->user()->id}:{$key}:{$part}";
    }

    private function maxRows(): int
    {
        return (int) config('stock.max_order_rows');
    }

    private function maxParts(): int
    {
        return (int) ceil($this->maxRows() / max(1, (int) config('stock.order_part_rows')));
    }
}
