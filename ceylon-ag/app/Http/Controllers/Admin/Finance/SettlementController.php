<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\CollectionMethod;
use App\Http\Controllers\Controller;
use App\Models\RiderSettlement;
use App\Models\User;
use App\Services\Finance\FinanceService;
use App\Services\Finance\SettlementReceiptPdf;
use App\Services\Riders\RiderDay;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Money riders hand over to the company: record (partial is fine), history, receipt, void. */
class SettlementController extends Controller
{
    /** The handover list now lives on the Finance page (Transaction history). */
    public function index(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', RiderSettlement::class);

        return redirect()->to(route('admin.finance.index', $request->query()).'#history');
    }

    public function store(Request $request, FinanceService $finance, RiderDay $days): RedirectResponse
    {
        $this->authorize('create', RiderSettlement::class);
        $data = $request->validate([
            'rider_id' => ['required', 'integer'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999.99'],
            'payment_method' => ['required', Rule::enum(CollectionMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:500'],
            // Payment date (Sri Lanka). The older form sent a date and time (received_at).
            'received_on' => ['required_without:received_at', 'nullable', 'date_format:Y-m-d'],
            'received_at' => ['required_without:received_on', 'nullable', 'date'],
            'for_date' => ['nullable', 'date_format:Y-m-d'], // the delivery day this money is for
            'key' => ['required', 'uuid'],
        ], [
            'amount.gt' => 'Enter the amount you physically received.',
            'amount.required' => 'Enter the amount you physically received.',
            'received_on.required_without' => 'Choose the payment date.',
        ]);

        $rider = User::deliveryMen()->find($data['rider_id'])
            ?? throw ValidationException::withMessages(['rider_id' => 'Choose a rider from the list.']);
        // Dates are Sri Lanka time, stored as UTC. A payment dated today is stamped now;
        // an earlier day keeps that day (noon), so date filters put it on the right day.
        $receivedAt = isset($data['received_on'])
            ? ($data['received_on'] === LocalTime::date() ? now()->toImmutable() : CarbonImmutable::parse($data['received_on'].' 12:00', LocalTime::tz())->utc())
            : CarbonImmutable::parse($data['received_at'], LocalTime::tz())->utc();
        $forDate = isset($data['for_date']) ? RiderDay::day($data['for_date']) : null;
        if (isset($data['for_date']) && $forDate !== $data['for_date']) {
            throw ValidationException::withMessages(['for_date' => 'The delivery date cannot be in the future.']);
        }
        if ($forDate && $receivedAt->lt(LocalTime::startOfDay($forDate))) {
            throw ValidationException::withMessages(['received_on' => 'The handover date cannot be before the delivery date.']);
        }
        if ($receivedAt->isAfter(now()->addMinute())) {
            throw ValidationException::withMessages([isset($data['received_on']) ? 'received_on' : 'received_at' => 'The payment date cannot be in the future.']);
        }
        $settlement = $finance->settle($rider, number_format((float) $data['amount'], 2, '.', ''), CollectionMethod::from($data['payment_method']),
            $request->user(), $data['payment_reference'] ?? null, $data['remarks'] ?? null, $data['key'], $receivedAt, $forDate);

        $back = route('admin.finance.index', array_filter(['rider' => $rider->id, 'day' => $forDate])).'#rider-payment';

        return redirect()->to($back)
            ->with('status', 'Handover confirmed: '.Money::format($settlement->amount)." received from {$rider->name} ({$settlement->reference}). "
                .($forDate ? 'Still due for '.Carbon::parse($forDate)->format('d M Y').': '.Money::format($days->summary($rider, $forDate)['due']).' · '.$days->summary($rider, $forDate)['status']['label'].'. ' : '')
                .'Total still owed: '.Money::format(max(0, (float) $settlement->balance_after)).'.');
    }

    /** The receipt (printable). */
    public function show(RiderSettlement $settlement): View
    {
        $this->authorize('view', $settlement);

        return view('admin.finance.settlements.show', ['settlement' => $settlement->load(['rider', 'receiver:id,name', 'voider:id,name'])]);
    }

    public function pdf(RiderSettlement $settlement, SettlementReceiptPdf $receipt): StreamedResponse
    {
        $this->authorize('view', $settlement);
        $stream = $receipt->render($settlement->load(['rider', 'receiver']));

        return response()->streamDownload(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, "receipt-{$settlement->reference}.pdf", ['Content-Type' => 'application/pdf']);
    }

    public function void(Request $request, RiderSettlement $settlement, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $settlement);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], ['reason.required' => 'Give a reason for cancelling.'])['reason'];
        $finance->voidSettlement($settlement, $request->user(), $reason);

        return back()->with('status', "Handover {$settlement->reference} cancelled. It stays in the history, no longer counts, and {$settlement->rider->name} owes that amount again.");
    }

    /** Cancel several handovers at once (reason required). Each is reversed and kept, marked Cancelled. */
    public function bulkVoid(Request $request, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', RiderSettlement::class);
        $data = $request->validate([
            'settlements' => ['required', 'array', 'min:1', 'max:200'],
            'settlements.*' => ['integer', 'distinct'],
            'expected' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'confirm' => ['accepted'],
        ], ['settlements.required' => 'Select the payments to cancel.', 'reason.required' => 'Give a reason for cancelling.', 'confirm.accepted' => 'Tick the box to confirm.']);
        if ((int) $data['expected'] !== count($data['settlements'])) {
            return back()->withErrors(['settlements' => 'The selection changed. Nothing was cancelled; check it and try again.']);
        }

        $rows = RiderSettlement::whereKey($data['settlements'])->get();
        if ($rows->count() !== count($data['settlements']) || $rows->contains(fn ($s) => $s->isVoided())) {
            return back()->withErrors(['settlements' => 'Some selected payments are already cancelled or no longer exist. Nothing was cancelled.']);
        }
        DB::transaction(fn () => $rows->each(fn ($s) => $finance->voidSettlement($s, $request->user(), $data['reason'])));

        return back()->with('status', $rows->count().' '.Str::plural('payment', $rows->count()).' cancelled. They stay in the history marked Cancelled, and the riders\' balances were recalculated.');
    }
}
