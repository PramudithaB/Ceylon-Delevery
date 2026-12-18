<?php

use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\DeliveryManOnly;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => AdminOnly::class,
            'delivery_man' => DeliveryManOnly::class,
            'api.client' => AuthenticateApiClient::class,
        ]);

        // The external API always answers in JSON and sends the same security headers.
        $middleware->api(prepend: [ForceJsonResponse::class], append: [SecurityHeaders::class]);

        // Runs on every web request: logs out accounts deactivated mid-session.
        $middleware->web(append: [
            EnsureAccountIsActive::class,
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
