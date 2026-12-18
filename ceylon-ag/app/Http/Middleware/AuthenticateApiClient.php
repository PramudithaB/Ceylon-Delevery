<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token authentication for external systems: `Authorization: Bearer cag_xxxxxxxx_…`.
 * Usage: `api.client:items:write`.
 */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $client = ApiClient::findByToken($request->bearerToken());

        if (! $client || ! $client->is_active) {
            return response()->json(['message' => 'Missing, invalid or revoked API token.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        if (! $client->allows($ability)) {
            return response()->json(['message' => "This token is not allowed to use {$ability}."], 403);
        }

        // At most one write per minute for this bookkeeping field.
        if (! $client->last_used_at || $client->last_used_at->lt(now()->subMinute())) {
            $client->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
