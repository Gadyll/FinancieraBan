<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->alias([
            'mybank.auth'       => \App\Http\Middleware\MyBankAuth::class,
            'mybank.admin_only' => \App\Http\Middleware\AdminOnlyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            $hasActiveSession = (bool) session('mybank_access_token');
            $targetUrl = $hasActiveSession
                ? route('dashboard', [], false)
                : route('login', ['logged_out' => 1], false);

            $message = $hasActiveSession
                ? 'La sesión activa cambió en otra pestaña. Se sincronizó esta ventana automáticamente.'
                : 'Tu sesión expiró o se cerró en otra pestaña. Inicia sesión nuevamente.';

            if ($hasActiveSession && $request->hasSession()) {
                $request->session()->flash('warning', $message);
            }

            if ($request->headers->get('X-MyBank-Turbo') === '1' || $request->expectsJson()) {
                return response()->json([
                    'error'      => $message,
                    'redirect'   => $targetUrl,
                    'csrf_token' => $request->hasSession() ? $request->session()->token() : '',
                ], 419)->withHeaders([
                    'X-MyBank-Session-Mismatch' => '1',
                    'X-MyBank-Auth-Redirect'    => $targetUrl,
                    'Cache-Control'             => 'private, no-cache, no-store, must-revalidate',
                ]);
            }

            if ($hasActiveSession) {
                return redirect()->to($targetUrl, 303);
            }

            return redirect()->route('login', ['logged_out' => 1])
                ->withErrors(['login' => $message]);
        });
    })->create();
