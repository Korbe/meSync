<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Newsletter unsubscribe: signed link and one-click from the mail client, without a session
        $middleware->validateCsrfTokens(except: ['newsletter/unsubscribe/*']);

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\ProtectDemoProfile::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Stale CSRF token where the session popup doesn't run (it handles the app pages and keeps
        // the entries): signing in/out, password pages and plain forms. Back with a fresh token
        // instead of the "Page Expired" error page.
        $exceptions->respond(function ($response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 419 || $request->expectsJson()) {
                return $response;
            }

            if ($request->routeIs('logout')) {
                return redirect()->route('login');
            }

            $guestPage = $request->routeIs('login', 'login.*', 'two-factor.*', 'password.*', 'register*', 'user-password.*');

            if ($guestPage || ! $request->header('X-Inertia')) {
                // Login and password pages show the "status", the app pages the "error" toast
                return back()->with($guestPage ? 'status' : 'error', 'Die Seite war abgelaufen – bitte noch einmal versuchen.');
            }

            return $response;
        });
    })->create();
