<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderSettlement;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use App\Services\Riders\RiderDay;
use App\Support\Filters\Period;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Finance overview and each rider's financial profile. Admins only. */
class FinanceController extends Controller
{
    /**
     * The Finance page, kept simple: Actual Income (COD collected from customers) and Collected
     * Income (money Admin received from riders, the main income) for the chosen dates, Rider
     * Payment, and the transaction history of handovers.
     */
    public function index(Request $request, FinanceCalculator $finance, RiderDay $days): View
    {
        $this->authorize('viewAny', CodCollection::class);
        $period = Period::fromRequest($request, 'today');
        $f = array_filter($request->validate([
            'rider' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:received,voided'],
            'method' => ['nullable', Rule::enum(CollectionMethod::class)],
            'q' => ['nullable', 'string', 'max:60'],
        ]), fn ($v) => $v !== null && $v !== '');

        // History is filtered by the handover date (received_at), never by parcel dates.
        $history = RiderSettlement::query()
            ->when($period->from, fn ($q, $d) => $q->where('received_at', '>=', $d))
            ->when($period->to, fn ($q, $d) => $q->where('received_at', '<', $d))
            ->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('reference', strtoupper(trim($s)))->orWhere('payment_reference', trim($s))
                ->orWhereHas('rider', fn ($r) => $r->where('name', 'like', '%'.trim($s).'%'))));
        $transactions = (clone $history)->with(['rider:id,name', 'receiver:id,name', 'voider:id,name'])->latest('received_at')->latest('id')->paginate(20)->withQueryString();

        // "COD collected" on each row: the rider's cash COD collected up to that payment.
        $collectedUpTo = [];
        foreach ($transactions as $t) {
            $collectedUpTo[$t->id] = $finance->riderBalances([$t->rider_id], $t->received_at->copy()->addSecond())[$t->rider_id]['held'];
        }

        $riders = $finance->handoverRiders();
        // Rider Payment: one rider and the date their parcels were given.
        $paymentDay = RiderDay::day($request->query('day'));
        $paymentRider = $request->query('rider') ? User::deliveryMen()->where('status', User::STATUS_APPROVED)->find((int) $request->query('rider')) : null;

        return view('admin.finance.index', [
            'period' => $period,
            'filters' => $f,
            // A. Actual Income: COD collected from customers (collected or verified, never voided).
            'actualIncome' => Money::fromCents(FinanceCalculator::cents($finance->collections($period->from, $period->to)->counting()->sum('collected_amount'))),
            'actualCount' => $finance->collections($period->from, $period->to)->counting()->count(),
            // B. Collected Income: only handovers Admin confirmed as received (cancelled ones excluded).
            'collectedIncome' => Money::fromCents(FinanceCalculator::cents($finance->settlements($period->from, $period->to)->sum('amount'))),
            'collectedCount' => $finance->settlements($period->from, $period->to)->count(),
            'outstanding' => Money::fromCents($riders->sum(fn ($r) => max(0, Money::toCents($r['balance'])))),
            'handoverRiders' => $riders,
            'payment' => $paymentRider ? $days->summary($paymentRider, $paymentDay) : null,
            'paymentDay' => $paymentDay,
            'methods' => CollectionMethod::cases(),
            'key' => (string) Str::uuid(),
            'transactions' => $transactions,
            'collectedUpTo' => $collectedUpTo,
            'historyTotal' => (clone $history)->where('status', RiderSettlement::RECEIVED)->sum('amount'),
            'riderOptions' => User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name']),
            'attention' => [
                'verify' => CodCollection::where('status', CollectionStatus::PendingVerification->value)->count(),
                'differences' => CodCollection::where('review_status', 'pending')->whereNotNull('active_key')->count(),
            ],
        ]);
    }

    /** A rider's complete financial history; the date filter applies to each record's own date. */
    public function rider(Request $request, User $rider, FinanceCalculator $finance): View
    {
        // A former rider (now Admin) keeps their financial history page.
        abort_unless($rider->isDeliveryMan() || User::whereKey($rider->id)->withRiderRecords()->exists(), 404);
        $this->authorize('viewAny', CodCollection::class);
        $period = Period::fromRequest($request, 'all');

        $all = $finance->riderBalances([$rider->id])[$rider->id];
        $delivered = $finance->riderDelivered([$rider->id], $period->from, $period->to)[$rider->id] ?? ['count' => 0, 'expected' => 0];
        $inPeriod = fn ($q, string $col) => $q->when($period->from, fn ($q, $d) => $q->where($col, '>=', $d))->when($period->to, fn ($q, $d) => $q->where($col, '<', $d));
        $collections = fn () => $inPeriod(CodCollection::where('rider_id', $rider->id), 'collected_at');
        $handovers = fn () => $inPeriod(RiderSettlement::where('rider_id', $rider->id), 'received_at');

        // Daily history: collections by the day they were collected, handovers by the day they were received.
        $dailyCollections = $collections()->counting()
            ->selectRaw(LocalTime::dateSql('collected_at').' as day, COUNT(*) as n, SUM(collected_amount) as total')->groupBy('day')->orderByDesc('day')->get();
        $dailyHandovers = $handovers()->received()
            ->selectRaw(LocalTime::dateSql('received_at').' as day, COUNT(*) as n, SUM(amount) as total')->groupBy('day')->orderByDesc('day')->get();

        $methods = [];
        foreach (CollectionMethod::cases() as $m) {
            $methods[$m->value] = ['label' => $m->label(), 'collected' => 0, 'handed' => 0];
        }
        foreach ($collections()->counting()->selectRaw('payment_method, SUM(collected_amount) as t')->groupBy('payment_method')->get() as $row) {
            $methods[$row->payment_method->value]['collected'] = FinanceCalculator::cents($row->t);
        }
        foreach ($handovers()->received()->selectRaw('payment_method, SUM(amount) as t')->groupBy('payment_method')->get() as $row) {
            $methods[$row->payment_method->value]['handed'] = FinanceCalculator::cents($row->t);
        }

        return view('admin.finance.rider', [
            'rider' => $rider,
            'period' => $period,
            'money' => [
                'delivered' => $delivered['count'],
                'expected' => Money::fromCents($delivered['expected']),
                'collected' => Money::fromCents(FinanceCalculator::cents($collections()->counting()->sum('collected_amount'))),
                'cash' => Money::fromCents(FinanceCalculator::cents($collections()->where('status', CollectionStatus::Collected->value)->sum('collected_amount'))),
                'settled' => Money::fromCents(FinanceCalculator::cents($handovers()->received()->sum('amount'))),
                'handovers' => $handovers()->received()->count(),
                'cancelled' => $handovers()->where('status', RiderSettlement::VOIDED)->count(),
                'differences' => Money::fromCents(FinanceCalculator::cents($collections()->whereNotNull('active_key')->sum('difference'))),
                // What the rider owes is always "now", whatever the period: it is every record so far.
                'balance' => Money::fromCents($all['balance']),
                'balance_cents' => $all['balance'],
                'held_all' => Money::fromCents($all['held']),
                'adjustments_all' => Money::fromCents($all['adjustments']),
                'settled_all' => Money::fromCents($all['settled']),
            ],
            'methods' => array_filter($methods, fn ($m) => $m['collected'] || $m['handed']),
            'dailyCollections' => $dailyCollections,
            'dailyHandovers' => $dailyHandovers,
            'collections' => $collections()->with(['unit:id,unit_code,order_number,customer_name', 'recorder:id,name'])->latest('collected_at')->latest('id')->paginate(15, ['*'], 'collections')->withQueryString(),
            'settlements' => $handovers()->with(['rider:id,name', 'receiver:id,name', 'voider:id,name'])->latest('received_at')->latest('id')->get(),
            'adjustments' => $inPeriod(RiderAdjustment::where('rider_id', $rider->id), 'created_at')->with(['unit:id,unit_code', 'creator:id,name', 'reversal'])->latest()->latest('id')->get(),
            'paymentMethods' => CollectionMethod::cases(),
            'handoverRiders' => $finance->handoverRiders($rider->id),
            'key' => (string) Str::uuid(),
        ]);
    }
}
