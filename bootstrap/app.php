<?php

use App\Http\Middleware\AdminBypassRole;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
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
        $trustedProxies = env('TRUSTED_PROXIES');
        $middleware->trustProxies(
            at: $trustedProxies ? array_map('trim', explode(',', $trustedProxies)) : ['127.0.0.1', '::1']
        );
        $middleware->alias([
            'role' => AdminBypassRole::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        ]);
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('web', CheckMaintenanceMode::class);
        $middleware->appendToGroup('web', EnsureUserIsActive::class);
        $middleware->appendToGroup('api', CheckMaintenanceMode::class);
        $middleware->appendToGroup('api', EnsureUserIsActive::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('login') || $request->is('track') || $request->is('request-sample')) {
                $seconds = $e->getHeaders()['Retry-After'] ?? 60;
                $field = $request->is('request-sample') ? 'farmerName' : 'email';
                return back()->withErrors([
                    $field => 'Too many attempts. Please try again in ' . ceil($seconds / 60) . ' minute(s).',
                ])->withInput();
            }
        });
    })->create();
