<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\User;
use App\Services\DashboardMetrics;
use App\Services\Orders\DeliveryTotals;
use App\Support\Filters\Period;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** The date choices on the dashboard (Period presets, without "All time"). */
    public const PRESETS = ['today', 'yesterday', 'week', 'month', 'last_month', 'custom'];

    /** The longest custom range, in days, so a typo cannot ask for decades of daily points. */
    public const MAX_DAYS = 366;

    /** Session key of the last valid range, so a refresh or coming back keeps it. */
    private const SESSION_KEY = 'admin_dashboard_period';

    public function index(Request $request, DashboardMetrics $metrics, DeliveryTotals $deliveries): View|RedirectResponse
    {
        // No date in the address: the last range chosen in this session, or Today.
        $fromAddress = $request->hasAny(['period', 'from', 'to']);
        $input = $fromAddress
            ? $request->only(['period', 'from', 'to'])
            : $request->session()->get(self::SESSION_KEY, ['period' => 'today']);

        $validator = Validator::make($input, [
            'period' => ['nullable', Rule::in(self::PRESETS)],
            'from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'before_or_equal:'.LocalTime::date()],
            'to' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'from.required_if' => 'Choose a start date.',
            'to.required_if' => 'Choose an end date.',
            'to.after_or_equal' => 'The end date cannot be before the start date.',
            'from.before_or_equal' => 'The start date cannot be in the future.',
        ], ['from' => 'start date', 'to' => 'end date']);
        $validator->after(function ($v) use ($input) {
            $from = $input['from'] ?? null;
            $to = $input['to'] ?? null;
            if (! $v->errors()->any() && ($input['period'] ?? null) === 'custom' && $from && $to
                && CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= self::MAX_DAYS) {
                $v->errors()->add('to', 'Choose a range of at most '.self::MAX_DAYS.' days.');
            }
        });

        if ($validator->fails()) {
            if (! $fromAddress) {
                // A remembered range that no longer passes: start again from Today.
                $request->session()->forget(self::SESSION_KEY);

                return redirect()->route('admin.dashboard', ['period' => 'today']);
            }

            // Back to the last valid range, with the message and the dates typed.
            return redirect()->route('admin.dashboard', $request->session()->get(self::SESSION_KEY, ['period' => 'today']))
                ->withErrors($validator)->withInput(Arr::only($input, ['from', 'to']));
        }

        $data = $validator->validated();
        $period = Period::make($data['period'] ?? (isset($data['from']) ? 'custom' : 'today'), $data['from'] ?? null, $data['to'] ?? null);
        $request->session()->put(self::SESSION_KEY, $period->query());

        // New registrations without a role first, then Delivery Men waiting for approval.
        $pendingRegistrations = User::where('status', User::STATUS_PENDING)
            ->orderByRaw("CASE WHEN role = 'pending' THEN 0 ELSE 1 END")->orderByDesc('created_at')->limit(10)->get();

        $recentParcels = Parcel::with('deliveryMan:id,name')->latest('id')->limit(6)->get();

        return view('admin.dashboard', [
            'period' => $period,
            'm' => $metrics->forRange($period->from, $period->to),
            'orders' => $deliveries->get($period->from, $period->to),
            'pendingRegistrations' => $pendingRegistrations,
            'pendingCount' => User::where('status', User::STATUS_PENDING)->count(),
            'recentParcels' => $recentParcels,
        ]);
    }
}
