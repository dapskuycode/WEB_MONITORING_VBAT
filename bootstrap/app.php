<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\KeepAppUsersInTheApp;
use App\Http\Middleware\LmsRequestCorrelation;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('api', [
            LmsRequestCorrelation::class,
        ]);
        // Fortify registers its passkey and two-factor routes itself; app users must not reach them.
        $middleware->appendToGroup('web', [KeepAppUsersInTheApp::class.':fortify']);
        // Logged-in users hitting guest pages go through role routing, not /dashboard (BUG-005).
        $middleware->redirectUsersTo('/home');
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? response()->json(['success' => false, 'message' => 'Terlalu banyak percobaan. Coba lagi dalam '.($e->getHeaders()['Retry-After'] ?? 60).' detik.'], 429, $e->getHeaders())
            : null);
    })->create();
