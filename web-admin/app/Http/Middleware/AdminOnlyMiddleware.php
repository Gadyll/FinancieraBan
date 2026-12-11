<?php

namespace App\Http\Middleware;

use App\Services\MyBankApi;
use Closure;
use Illuminate\Http\Request;

class AdminOnlyMiddleware
{
    /**
     * Valida en cada petición el usuario autenticado real (verificado contra JWT + FastAPI /auth/me)
     * y nunca confía únicamente en valores cacheados del frontend o de respuestas previas.
     */
    public function handle(Request $request, Closure $next)
    {
        $api    = app(MyBankApi::class);
        $access = (string) session('mybank_access_token', '');

        if ($access === '') {
            return $this->redirectOrJsonLogin($request);
        }

        // Obtener el usuario ya verificado en tiempo real por MyBankAuth en esta petición;
        // si por cualquier motivo no está presente, consultarlo directamente en FastAPI /auth/me.
        $verifiedUser = $request->attributes->get('mybank_verified_user');
        if (!is_array($verifiedUser)) {
            $me = $api->me($access);
            if (!$me['ok'] || !is_array($me['data'])) {
                session()->forget([
                    'mybank_access_token',
                    'mybank_refresh_token',
                    'mybank_token_expires_at',
                    'mybank_user',
                    'mybank_user_token_hash',
                    'mybank_user_verified_at',
                ]);
                return $this->redirectOrJsonLogin($request);
            }

            $verifiedUser = $me['data'];
            session([
                'mybank_user'             => $verifiedUser,
                'mybank_user_token_hash'  => hash('sha256', $access),
                'mybank_user_verified_at' => time(),
            ]);
            $request->attributes->set('mybank_verified_user', $verifiedUser);
        }

        $realRole = strtoupper((string) ($verifiedUser['role'] ?? ''));
        $claims   = $api->jwtClaims($access) ?? [];
        $jwtRole  = isset($claims['role']) ? strtoupper((string) $claims['role']) : $realRole;

        if ($realRole === 'ADMIN' && $jwtRole === 'ADMIN') {
            return $next($request);
        }

        $actualUid  = (string) ($verifiedUser['id'] ?? '');
        $actualName = (string) ($verifiedUser['username'] ?? 'actual');
        $dashUrl    = route('dashboard', [], false);
        $warnMsg    = "La sesión activa pertenece a «{$actualName}» (Cobrador). Esa sección o acción es exclusiva de Administrador.";

        // Si viene desde navegación SPA/Turbo, redirigir limpiamente al Dashboard del usuario activo con aviso claro
        if ($request->headers->get('X-MyBank-Turbo') === '1') {
            session()->flash('warning', $warnMsg);

            return response()->json([
                'error'    => 'Solo administradores pueden realizar esta acción.',
                'message'  => $warnMsg,
                'redirect' => $dashUrl,
            ], 403)->withHeaders([
                'X-MyBank-Auth-Redirect' => $dashUrl,
                'X-MyBank-User-Id'       => $actualUid,
                'X-MyBank-User-Role'     => $realRole,
                'X-MyBank-Username'      => $actualName,
                'Cache-Control'          => 'private, no-cache, no-store, must-revalidate',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'error'    => 'Solo administradores pueden realizar esta acción.',
                'redirect' => $dashUrl,
            ], 403);
        }

        session()->flash('warning', $warnMsg);
        return redirect()->to($dashUrl, 303);
    }

    private function redirectOrJsonLogin(Request $request)
    {
        $loginUrl = route('login', [], false);
        if ($request->headers->get('X-MyBank-Turbo') === '1' || $request->expectsJson()) {
            return response()->json([
                'error'    => 'Sesión inválida. Inicia sesión nuevamente.',
                'redirect' => $loginUrl,
            ], 401)->header('X-MyBank-Auth-Redirect', $loginUrl);
        }

        return redirect()->route('login')->withErrors(['login' => 'Sesión inválida. Inicia sesión nuevamente.']);
    }
}
