<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceService;
use App\Support\Filters\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** COD collections: the list, recording one for a delivered parcel, verifying, reviewing and voiding. */
class CollectionController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', CodCollection::class);
        $period = Period::fromRequest($request, 'all');
        $f = array_filter($request->validate([
            'status' => ['nullable', Rule::enum(CollectionStatus::class)],
            'method' => ['nullable', Rule::enum(CollectionMethod::class)],
            'rider' => ['nullable', 'integer'],
            'review' => ['nullable', 'in:pending,approved,rejected'],
            'q' => ['nullable', 'string', 'max:100'],
        ]), fn ($v) => $v !== null && $v !== '');

        $collections = CodCollection::query()
            ->when($period->from, fn ($q, $d) => $q->where('collected_at', '>=', $d))
            ->when($period->to, fn ($q, $d) => $q->where('collected_at', '<', $d))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m))
            ->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))
            ->when($f['review'] ?? null, fn ($q, $r) => $q->where('review_status', $r)->when($r === 'pending', fn ($q) => $q->whereNotNull('active_key')))
            ->when($f['q'] ?? null, function ($q, $term) {
                $code = strtoupper(trim($term));
                $q->where(fn ($w) => $w->where('payment_reference', trim($term))
                    ->orWhereHas('unit', fn ($u) => $u->where('order_number', trim($term))->orWhere('waybill_code', $code)->orWhere('unit_code', $code)));
            })
            ->with(['unit:id,unit_code,order_number,waybill_code,customer_name', 'rider:id,name', 'recorder:id,name', 'verifier:id,name', 'reviewer:id,name'])
            ->latest('collected_at')->latest('id')->paginate(30)->withQueryString();

        return view('admin.finance.collections', [
            'collections' => $collections,
            'filters' => $f,
            'period' => $period,
            'riders' => User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** An Admin records the payment for a delivered parcel that has none (e.g. marked Delivered on Shipping). */
    public function store(Request $request, FinanceService $finance): RedirectResponse
    {
        $this->authorize('create', CodCollection::class);
        $data = $request->validate([
            'stock_unit_id' => ['required', 'integer', 'exists:stock_units,id'],
            'amount' => ['required', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'payment_method' => ['required', Rule::enum(CollectionMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'key' => ['nullable', 'uuid'],
        ]);

        $unit = StockUnit::findOrFail($data['stock_unit_id']);
        $c = $finance->recordCollection($unit, number_format((float) $data['amount'], 2, '.', ''), CollectionMethod::from($data['payment_method']),
            $request->user(), $data['payment_reference'] ?? null, $data['remarks'] ?? null, $data['key'] ?? null);

        return back()->with('status', "Collection recorded for {$unit->unit_code}: {$c->status->label()}.");
    }

    public function verify(Request $request, CodCollection $collection, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $collection);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;
        $finance->verify($collection, $request->user(), $note);

        return back()->with('status', "Payment verified: {$collection->payment_method->label()} {$collection->payment_reference}. It now counts as collected.");
    }

    public function reject(Request $request, CodCollection $collection, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $collection);
        $note = $request->validate(['note' => ['required', 'string', 'max:255']], ['note.required' => 'Say why the payment is rejected.'])['note'];
        $finance->reject($collection, $request->user(), $note);

        return back()->with('status', 'Payment rejected. It is not counted as collected; the parcel shows as COD outstanding until a correct payment is recorded.');
    }

    public function review(Request $request, CodCollection $collection, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $collection);
        $data = $request->validate(['decision' => ['required', 'in:approve,charge'], 'note' => ['nullable', 'string', 'max:255']]);
        $finance->review($collection, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);

        return back()->with('status', $data['decision'] === 'approve' ? 'Difference accepted.' : 'Difference charged to the rider. It is added to what they owe.');
    }

    public function void(Request $request, CodCollection $collection, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $collection);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Give a reason for voiding.'])['reason'];
        $finance->void($collection, $request->user(), $reason);

        return back()->with('status', 'Collection voided. It stays in the history; a correct one can be recorded now.');
    }

    /** Void several collections at once (reason required). Each is kept, marked voided, and stops counting. */
    public function bulkVoid(Request $request, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', CodCollection::class);
        $data = $request->validate([
            'collections' => ['required', 'array', 'min:1', 'max:200'],
            'collections.*' => ['integer', 'distinct'],
            'expected' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'confirm' => ['accepted'],
        ], ['collections.required' => 'Select the collections to void.', 'reason.required' => 'Give a reason for voiding.', 'confirm.accepted' => 'Tick the box to confirm.']);
        if ((int) $data['expected'] !== count($data['collections'])) {
            return back()->withErrors(['collections' => 'The selection changed. Nothing was voided; check it and try again.']);
        }
        $rows = CodCollection::whereKey($data['collections'])->whereNotNull('active_key')->get();
        if ($rows->count() !== count($data['collections'])) {
            return back()->withErrors(['collections' => 'Some selected collections are already voided or rejected. Nothing was voided.']);
        }
        DB::transaction(fn () => $rows->each(fn ($c) => $finance->void($c, $request->user(), $data['reason'])));

        return back()->with('status', $rows->count().' '.Str::plural('collection', $rows->count()).' voided. They stay in the history; Actual Income and the riders\' balances were recalculated.');
    }
}
