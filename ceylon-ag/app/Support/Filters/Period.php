<?php

namespace App\Support\Filters;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * A date range for finance pages and reports: today, this week, this month, all time or custom.
 * Days are Sri Lanka days. $from (inclusive) and $to (exclusive: the start of the day after
 * the last day) are UTC instants, ready for queries; firstDay() / lastDay() are the dates shown.
 */
final class Period
{
    public const PRESETS = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month', 'all' => 'All time', 'custom' => 'Custom'];

    private function __construct(
        public readonly string $preset,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
    ) {}

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $data = $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(self::PRESETS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $preset = $data['period'] ?? (isset($data['from']) || isset($data['to']) ? 'custom' : $default);

        return self::make($preset, $data['from'] ?? null, $data['to'] ?? null);
    }

    /** A period from already-validated values: a preset key, or 'custom' with Y-m-d dates (either may be open). */
    public static function make(string $preset, ?string $from = null, ?string $to = null): self
    {
        if ($preset !== 'custom' && $preset !== 'all') {
            [$first, $last] = self::presetDates()[$preset];

            return new self($preset, LocalTime::startOfDay($first), LocalTime::dayRange($last)[1]);
        }

        return match ($preset) {
            'all' => new self($preset, null, null),
            default => new self('custom',
                $from ? LocalTime::startOfDay($from) : null,
                $to ? LocalTime::dayRange($to)[1] : null),
        };
    }

    /**
     * The first and last Sri Lanka date of each preset, for pages that filter with from/to dates.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function presetDates(): array
    {
        $today = LocalTime::now()->startOfDay();

        return [
            'today' => [$today->toDateString(), $today->toDateString()],
            'yesterday' => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            'week' => [$today->startOfWeek()->toDateString(), $today->toDateString()],
            'month' => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
        ];
    }

    /** Which preset a from/to pair matches (for highlighting the button), or null. */
    public static function presetFor(?string $from, ?string $to): ?string
    {
        foreach (self::presetDates() as $key => [$first, $last]) {
            if ($from === $first && $to === $last) {
                return $key;
            }
        }

        return null;
    }

    public function label(): string
    {
        if ($this->preset !== 'custom') {
            return self::PRESETS[$this->preset];
        }

        return ($this->firstDay()?->format('d M Y') ?? 'Start').' – '.($this->lastDay()?->format('d M Y') ?? 'today');
    }

    /** The first Sri Lanka day in the range. */
    public function firstDay(): ?CarbonImmutable
    {
        return $this->from?->setTimezone(LocalTime::tz());
    }

    /** The last Sri Lanka day in the range. */
    public function lastDay(): ?CarbonImmutable
    {
        return $this->to?->subDay()->setTimezone(LocalTime::tz());
    }

    /** @return array<string, string> query parameters that recreate this period */
    public function query(): array
    {
        return $this->preset === 'custom'
            ? array_filter(['period' => 'custom', 'from' => $this->firstDay()?->toDateString(), 'to' => $this->lastDay()?->toDateString()])
            : ['period' => $this->preset];
    }
}
