<?php

namespace App\Http\Middleware;

use App\Services\MyBankApi;
use Closure;
use Illuminate\Http\Request;

class MyBankAuth
{
    /**
     * Segundos máximos entre re-verificaciones contra FastAPI /auth/me en peticiones GET normales.
     * Las mutaciones (POST/PATCH/PUT/DELETE) y rutas administrativas siempre re-verifican en tiempo real.
     */
    private const LIVE_VERIFY_INTERVAL_SECONDS = 15;

    public function handle(Request $request, Closure $next)
    {
        $access  = session('mybank_access_token');
        $refresh = session('mybank_refresh_token');

        if (!$access || !$refresh) {
            return $this->unauthenticatedResponse($request, 'Sesión inválida o finalizada. Por favor inicia sesión.');
        }

        $exp = session('mybank_token_expires_at');
        $api = app(MyBankApi::class);

        // ── Si el access token expira en < 60 segundos → renovar proactivamente ──
        if (is_numeric($exp) && time() >= ((int) $exp - 60)) {
            $ref = $api->refresh($refresh);

            if (!$ref['ok']) {
                return $this->unauthenticatedResponse($request, 'Sesión expirada. Inicia sesión nuevamente.');
            }

            $newAccess  = $ref['data']['access_token']  ?? null;
            $newRefresh = $ref['data']['refresh_token'] ?? null;

            if (!$newAccess || !$newRefresh) {
                return $this->unauthenticatedResponse($request, 'Error al renovar la sesión.');
            }

            session([
                'mybank_access_token'     => $newAccess,
                'mybank_refresh_token'    => $newRefresh,
                'mybank_token_expires_at' => $api->jwtExp($newAccess),
            ]);

            $access  = $newAccess;
            $refresh = $newRefresh;
        }

        // ── Validar identidad real del usuario autenticado (JWT claims + FastAPI /auth/me) ──
        $claims         = $api->jwtClaims($access) ?? [];
        $jwtUid         = isset($claims['sub']) ? (string) $claims['sub'] : '';
        $jwtRole        = isset($claims['role']) ? strtoupper((string) $claims['role']) : '';
        $cachedUser     = session('mybank_user');
        $cachedUid      = (is_array($cachedUser) && isset($cachedUser['id'])) ? (string) $cachedUser['id'] : '';
        $cachedRole     = (is_array($cachedUser) && isset($cachedUser['role'])) ? strtoupper((string) $cachedUser['role']) : '';
        $cachedToken    = (string) session('mybank_user_token_hash', '');
        $accessHash     = hash('sha256', $access);
        $lastVerifiedAt = (int) session('mybank_user_verified_at', 0);

        $isMutation   = !$request->isMethod('GET') && !$request->isMethod('HEAD');
        $isAdminRoute = $request->routeIs(
            'users.*',
            'audit.*',
            'clients.destroy',
            'clients.assign',
            'loans.surcharge'
        );

        $needsLiveVerify = !is_array($cachedUser)
            || $cachedToken !== $accessHash
            || $jwtUid === ''
            || $cachedUid !== $jwtUid
            || ($jwtRole !== '' && $cachedRole !== $jwtRole)
            || $isMutation
            || $isAdminRoute
            || ((time() - $lastVerifiedAt) >= self::LIVE_VERIFY_INTERVAL_SECONDS);

        if ($needsLiveVerify) {
            $me = $api->me($access);

            if (!$me['ok'] || !is_array($me['data'])) {
                $meStatus = (int) ($me['status'] ?? 0);
                // Si FastAPI está temporalmente inalcanzable (5xx) pero ya tenemos usuario verificado que coincide con el JWT, conservar sesión
                if ($meStatus >= 500 && is_array($cachedUser) && $jwtUid !== '' && $cachedUid === $jwtUid && ($jwtRole === '' || $cachedRole === $jwtRole)) {
                    $realUser = $cachedUser;
                } else {
                    // Intentar refresh (si token_version cambió en BD o el usuario fue desactivado, refresh también fallará con 401)
                    $ref = $api->refresh($refresh);
                    if (!$ref['ok']) {
                        return $this->unauthenticatedResponse($request, 'Tu sesión expiró o fue reemplazada por otro inicio de sesión.');
                    }

                    $newAccess  = $ref['data']['access_token']  ?? null;
                    $newRefresh = $ref['data']['refresh_token'] ?? null;

                    if (!$newAccess || !$newRefresh) {
                        return $this->unauthenticatedResponse($request, 'Error al renovar la sesión.');
                    }

                    $me = $api->me($newAccess);
                    if (!$me['ok'] || !is_array($me['data'])) {
                        return $this->unauthenticatedResponse($request, 'No se pudo validar la sesión activa.');
                    }

                    $access     = $newAccess;
                    $accessHash = hash('sha256', $newAccess);

                    session([
                        'mybank_access_token'     => $newAccess,
                        'mybank_refresh_token'    => $newRefresh,
                        'mybank_token_expires_at' => $api->jwtExp($newAccess),
                    ]);

                    $realUser = $me['data'];

                    session([
                        'mybank_user'             => $realUser,
                        'mybank_user_token_hash'  => $accessHash,
                        'mybank_user_verified_at' => time(),
                    ]);
                }
            } else {
                $realUser = $me['data'];

                session([
                    'mybank_user'             => $realUser,
                    'mybank_user_token_hash'  => $accessHash,
                    'mybank_user_verified_at' => time(),
                ]);
            }
        } else {
            $realUser = $cachedUser;
        }

        // Exponer el usuario verificado en el request actual para middlewares posteriores y controladores
        $request->attributes->set('mybank_verified_user', $realUser);

        $actualUid  = (string) ($realUser['id'] ?? '');
        $actualRole = strtoupper((string) ($realUser['role'] ?? ''));
        $actualName = (string) ($realUser['username'] ?? 'usuario');

        // ── Protección contra colisión de sesiones entre pestañas ──
        // Si la pestaña emisora fue renderizada para otro usuario/rol distinto al de la cookie activa,
        // bloqueamos cualquier acción o ruta cruzada y sincronizamos la pestaña limpiamente al Dashboard actual.
        $expectedTabUid = $request->headers->get('X-MyBank-Tab-User');
        if (($expectedTabUid === null || $expectedTabUid === '') && $request->has('_tab_user_id')) {
            $expectedTabUid = (string) $request->input('_tab_user_id');
        }
        $expectedTabRole = strtoupper((string) ($request->headers->get('X-MyBank-Tab-Role') ?: $request->input('_tab_user_role', '')));

        $uidMismatch  = ($expectedTabUid !== null && $expectedTabUid !== '' && (string) $expectedTabUid !== $actualUid);
        $roleMismatch = ($expectedTabRole !== '' && $expectedTabRole !== $actualRole);

        if ($uidMismatch || $roleMismatch) {
            $roleLabel = $actualRole === 'ADMIN' ? 'Administrador' : 'Cobrador';
            $dashUrl   = route('dashboard', [], false);
            $warnMsg   = "La sesión activa del navegador cambió a «{$actualName}» ({$roleLabel}). Se sincronizó esta pestaña automáticamente.";

            session()->flash('warning', $warnMsg);

            if ($this->isAjaxOrTurbo($request)) {
                return response()->json([
                    'error'    => $warnMsg,
                    'redirect' => $dashUrl,
                    'user'     => [
                        'id'       => $realUser['id'] ?? null,
                        'username' => $actualName,
                        'role'     => $actualRole,
                    ],
                ], 409)->withHeaders([
                    'X-MyBank-Session-Mismatch' => '1',
                    'X-MyBank-Auth-Redirect'    => $dashUrl,
                    'X-MyBank-User-Id'          => $actualUid,
                    'X-MyBank-User-Role'        => $actualRole,
                    'X-MyBank-Username'         => $actualName,
                    'Cache-Control'             => 'private, no-cache, no-store, must-revalidate',
                ]);
            }

            return redirect()->to($dashUrl, 303);
        }

        $response = $next($request);

        $response->headers->set('X-MyBank-User-Id', $actualUid);
        $response->headers->set('X-MyBank-User-Role', $actualRole);
        $response->headers->set('X-MyBank-Username', $actualName);

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (!str_contains($contentType, 'application/pdf')) {
            $response->headers->set('Cache-Control', 'private, no-cache, no-store, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Vary', 'Cookie, X-MyBank-Turbo');
        }

        return $response;
    }

    private function isAjaxOrTurbo(Request $request): bool
    {
        return $request->headers->get('X-MyBank-Turbo') === '1' || $request->expectsJson();
    }

    private function unauthenticatedResponse(Request $request, string $message)
    {
        $this->flushSession();
        $loginUrl = route('login', [], false);

        if ($this->isAjaxOrTurbo($request)) {
            return response()->json([
                'error'    => $message,
                'redirect' => $loginUrl,
            ], 401)->withHeaders([
                'X-MyBank-Auth-Redirect' => $loginUrl,
                'Cache-Control'          => 'private, no-cache, no-store, must-revalidate',
            ]);
        }

        return redirect()->route('login')->withErrors(['login' => $message]);
    }

    private function flushSession(): void
    {
        session()->forget([
            'mybank_access_token',
            'mybank_refresh_token',
            'mybank_token_expires_at',
            'mybank_user',
            'mybank_user_token_hash',
            'mybank_user_verified_at',
        ]);
    }
}
