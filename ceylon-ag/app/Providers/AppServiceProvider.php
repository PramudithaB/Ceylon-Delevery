<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Support\LocalTime;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production behind HTTPS: every generated link is https://, even if a proxy header is missing.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Pagination links use the Bootstrap 5 markup the admin and rider pages are styled for.
        Paginator::useBootstrapFive();

        // $date->local(): the same moment in Sri Lanka time, for display. Stored times stay UTC.
        foreach ([Carbon::class, CarbonImmutable::class] as $class) {
            $class::macro('local', fn () => $this->copy()->setTimezone(LocalTime::tz()));
        }

        // External stock API: per token, plus a per-IP limit that also slows token guessing.
        // Public parcel tracking: generous for a customer checking a parcel, too slow for scraping.
        RateLimiter::for('tracking', fn (Request $request) => [
            Limit::perMinute(20)->by('track-min:'.$request->ip()),
            Limit::perHour(300)->by('track-hour:'.$request->ip()),
        ]);

        RateLimiter::for('item-api', function (Request $request) {
            $client = $request->attributes->get('api_client');

            return [
                Limit::perMinute((int) config('stock.api_rate_per_minute'))->by('client:'.($client?->id ?? 'none')),
                Limit::perMinute(120)->by('ip:'.$request->ip()),
            ];
        });

        // Same rule as registration, used when a password is changed or reset.
        Password::defaults(fn () => Password::min(8)->letters()->mixedCase()->numbers());

        $this->recordAuthenticationEvents();
    }

    private function recordAuthenticationEvents(): void
    {
        $audit = fn () => app(AuditLogger::class);

        Event::listen(Login::class, function (Login $event) use ($audit): void {
            if ($event->user instanceof User) {
                $audit()->log('auth.login', $event->user, user: $event->user);
            }
        });

        Event::listen(Logout::class, function (Logout $event) use ($audit): void {
            if ($event->user instanceof User) {
                $audit()->log('auth.logout', $event->user, user: $event->user);
            }
        });

        // The attempted email is kept (not the password) so repeated guessing is visible.
        Event::listen(Failed::class, function (Failed $event) use ($audit): void {
            $audit()->log('auth.failed', $event->user instanceof User ? $event->user : null, new: [
                'email' => $event->credentials['email'] ?? null,
            ]);
        });

        Event::listen(Lockout::class, function (Lockout $event) use ($audit): void {
            $audit()->log('auth.lockout', new: ['email' => $event->request->input('email')]);
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event) use ($audit): void {
            if ($event->user instanceof User) {
                $audit()->log('auth.password_reset', $event->user, user: $event->user);
            }
        });
    }
}
