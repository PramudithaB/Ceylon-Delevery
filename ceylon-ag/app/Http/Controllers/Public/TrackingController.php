<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Tracking\PublicTracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Customers track a parcel by Order ID or Waybill ID, without an account.
 *
 * Besides the request limit (throttle:tracking), each visitor may miss (IDs not found) only
 * MAX_MISSES times per MISS_WINDOW and see at most MAX_FOUND different parcels an hour: far
 * more than a customer needs, too few to walk through IDs one after another. A successful
 * lookup does not reset the misses. Answers are never cached or indexed.
 */
class TrackingController extends Controller
{
    public const MAX_MISSES = 10;

    public const MISS_WINDOW = 900; // seconds

    public const MAX_FOUND = 40; // different parcels per visitor per hour

    public function show(Request $request, PublicTracking $tracking): Response|JsonResponse
    {
        $id = PublicTracking::normalise($request->query('id'));
        [$result, $error, $status] = [null, null, 200];

        $visitor = sha1((string) $request->ip());
        $missKey = 'track-miss:'.$visitor;
        $foundKey = 'track-found:'.$visitor;
        $wait = fn (string $key) => (int) ceil(RateLimiter::availableIn($key) / 60);

        if ($id === '') {
            [$error, $status] = ['Enter your Order ID or Waybill ID.', 422];
        } elseif (! PublicTracking::isWellFormed($id)) {
            [$error, $status] = ['That doesn\'t look like an Order ID or Waybill ID. Check it and try again (letters, numbers and dashes only).', 422];
        } elseif (RateLimiter::tooManyAttempts($missKey, self::MAX_MISSES)) {
            $minutes = $wait($missKey);
            [$error, $status] = ["Too many searches for IDs that weren't found. Please try again in {$minutes} ".str('minute')->plural($minutes).'.', 429];
        } elseif ($result = $tracking->find($id)) {
            // Count each parcel once per visitor, however often it is refreshed.
            $seen = 'track-seen:'.$visitor.':'.sha1(strtoupper($result['waybill_id']));
            if (! cache()->has($seen)) {
                if (RateLimiter::tooManyAttempts($foundKey, self::MAX_FOUND)) {
                    $minutes = $wait($foundKey);
                    [$result, $error, $status] = [null, "Too many parcels tracked from here. Please try again in {$minutes} ".str('minute')->plural($minutes).'.', 429];
                } else {
                    RateLimiter::hit($foundKey, 3600);
                    cache()->put($seen, true, 3600);
                }
            }
        } else {
            RateLimiter::hit($missKey, self::MISS_WINDOW);
            [$error, $status] = ['We couldn\'t find a parcel with that Order ID or Waybill ID. Check the ID on your order confirmation or delivery label and try again.', 404];
        }

        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

        if ($request->expectsJson()) {
            return response()->json([
                'found' => (bool) $result,
                'message' => $error,
                'html' => $result ? view('public.tracking.result', ['track' => $result])->render() : null,
            ], $status, $headers);
        }

        return response()->view('public.track', ['trackId' => $id, 'track' => $result, 'trackError' => $error], $status, $headers);
    }
}
