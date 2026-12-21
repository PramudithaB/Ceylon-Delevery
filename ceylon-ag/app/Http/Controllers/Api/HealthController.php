<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GET /api/health, for uptime monitors (e.g. UptimeRobot): 200 when the app and the database
 * answer, 503 otherwise. Says nothing about hosts, versions or settings; the reason for a
 * failure goes to the server log only.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $started = hrtime(true);
        try {
            DB::select('select 1');
            $database = 'ok';
        } catch (Throwable $e) {
            Log::warning('Health check: database unreachable', ['error' => $e->getMessage()]);
            $database = 'unreachable';
        }
        $ok = $database === 'ok';

        return response()->json([
            'status' => $ok ? 'ok' : 'error',
            'database' => $database,
            'response_ms' => (int) round((hrtime(true) - $started) / 1e6),
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
