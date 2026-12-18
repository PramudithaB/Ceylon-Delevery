<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeliveryManOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->isDeliveryMan(), 403, 'Delivery man access required.');
        abort_unless($user->isApproved(), 403, 'Your delivery account is not approved.');

        return $next($request);
    }
}
