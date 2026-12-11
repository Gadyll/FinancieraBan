<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\MyBankApi;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function home()
    {
        return session('mybank_access_token')
            ? redirect()->route('dashboard')
            : redirect()->route('login');
    }

    public function showLogin()
    {
        if (session('mybank_access_token') && session('mybank_user')) {
            return redirect()->route('dashboard');
        }

        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'private, no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache');
    }

    public function login(Request $request, MyBankApi $api)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $res = $api->login(trim($data['username']), $data['password']);

        if (!$res['ok']) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['login' => $api->errorMessage($res, 'Credenciales inválidas.')]);
        }

        $access  = $res['data']['access_token']  ?? null;
        $refresh = $res['data']['refresh_token'] ?? null;

        if (!$access || !$refresh) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['login' => 'Respuesta inválida del servidor de autenticación.']);
        }

        $me = $api->me($access);
        if (!$me['ok'] || !is_array($me['data'])) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['login' => $api->errorMessage($me, 'No se pudo verificar el perfil del usuario.')]);
        }

        // Invalidar micro-caché de lecturas previas y regenerar ID de sesión + CSRF token
        $api->invalidateCache();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        session([
            'mybank_access_token'     => $access,
            'mybank_refresh_token'    => $refresh,
            'mybank_token_expires_at' => $api->jwtExp($access),
            'mybank_user'             => $me['data'],
            'mybank_user_token_hash'  => hash('sha256', $access),
            'mybank_user_verified_at' => time(),
        ]);

        AuditLog::record(
            'auth',
            'login',
            'Inició sesión en el panel web',
            ['role' => $me['data']['role'] ?? 'UNKNOWN'],
            $me['data']['id'] ?? null,
            'user'
        );

        return redirect()->route('dashboard');
    }

    public function logout(Request $request, MyBankApi $api)
    {
        if (session('mybank_user')) {
            AuditLog::record('auth', 'logout', 'Cerró sesión en el panel web');
        }

        $api->invalidateCache();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $loginUrl = route('login', ['logged_out' => 1], false);

        if ($request->headers->get('X-MyBank-Turbo') === '1' || $request->expectsJson()) {
            return response()->json([
                'ok'       => true,
                'redirect' => $loginUrl,
            ])->withHeaders([
                'X-MyBank-Auth-Redirect' => $loginUrl,
                'Cache-Control'          => 'private, no-cache, no-store, must-revalidate',
            ]);
        }

        return redirect()->to($loginUrl);
    }

    /**
     * Endpoint ligero de sincronización entre pestañas: devuelve el estado real de la sesión activa
     * (verificando expiración/revocación contra FastAPI cuando corresponde) y el token CSRF vigente.
     */
    public function sessionStatus(Request $request, MyBankApi $api)
    {
        $headers = [
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            'Pragma'        => 'no-cache',
        ];

        $access  = session('mybank_access_token');
        $refresh = session('mybank_refresh_token');

        if (!$access || !$refresh) {
            return response()->json([
                'authenticated' => false,
                'user_id'       => null,
                'username'      => null,
                'role'          => null,
                'csrf_token'    => csrf_token(),
            ], 200, $headers);
        }

        $exp = session('mybank_token_expires_at');
        if (is_numeric($exp) && time() >= ((int) $exp - 60)) {
            $ref = $api->refresh($refresh);
            $newAccess  = $ref['ok'] ? ($ref['data']['access_token'] ?? null) : null;
            $newRefresh = $ref['ok'] ? ($ref['data']['refresh_token'] ?? null) : null;

            if (!$newAccess || !$newRefresh) {
                $this->clearAuthSession();
                return response()->json([
                    'authenticated' => false,
                    'user_id'       => null,
                    'username'      => null,
                    'role'          => null,
                    'csrf_token'    => csrf_token(),
                ], 200, $headers);
            }

            session([
                'mybank_access_token'     => $newAccess,
                'mybank_refresh_token'    => $newRefresh,
                'mybank_token_expires_at' => $api->jwtExp($newAccess),
            ]);
            $access  = $newAccess;
            $refresh = $newRefresh;
        }

        $cachedUser     = session('mybank_user');
        $accessHash     = hash('sha256', $access);
        $lastVerifiedAt = (int) session('mybank_user_verified_at', 0);

        if (!is_array($cachedUser) || session('mybank_user_token_hash') !== $accessHash || (time() - $lastVerifiedAt) >= 10) {
            $me = $api->me($access);
            if (!$me['ok'] || !is_array($me['data'])) {
                $meStatus = (int) ($me['status'] ?? 0);
                if ($meStatus >= 500 && is_array($cachedUser)) {
                    return response()->json([
                        'authenticated' => true,
                        'user_id'       => $cachedUser['id'] ?? null,
                        'username'      => $cachedUser['username'] ?? null,
                        'role'          => strtoupper((string) ($cachedUser['role'] ?? '')),
                        'csrf_token'    => csrf_token(),
                    ], 200, $headers);
                }

                $ref = $api->refresh($refresh);
                $newAccess  = $ref['ok'] ? ($ref['data']['access_token'] ?? null) : null;
                $newRefresh = $ref['ok'] ? ($ref['data']['refresh_token'] ?? null) : null;

                if (!$newAccess || !$newRefresh) {
                    $this->clearAuthSession();
                    return response()->json([
                        'authenticated' => false,
                        'user_id'       => null,
                        'username'      => null,
                        'role'          => null,
                        'csrf_token'    => csrf_token(),
                    ], 200, $headers);
                }

                $me = $api->me($newAccess);
                if (!$me['ok'] || !is_array($me['data'])) {
                    $this->clearAuthSession();
                    return response()->json([
                        'authenticated' => false,
                        'user_id'       => null,
                        'username'      => null,
                        'role'          => null,
                        'csrf_token'    => csrf_token(),
                    ], 200, $headers);
                }

                $accessHash = hash('sha256', $newAccess);
                session([
                    'mybank_access_token'     => $newAccess,
                    'mybank_refresh_token'    => $newRefresh,
                    'mybank_token_expires_at' => $api->jwtExp($newAccess),
                ]);
            }

            $cachedUser = $me['data'];
            session([
                'mybank_user'             => $cachedUser,
                'mybank_user_token_hash'  => $accessHash,
                'mybank_user_verified_at' => time(),
            ]);
        }

        return response()->json([
            'authenticated' => true,
            'user_id'       => $cachedUser['id'] ?? null,
            'username'      => $cachedUser['username'] ?? null,
            'role'          => strtoupper((string) ($cachedUser['role'] ?? '')),
            'csrf_token'    => csrf_token(),
        ], 200, $headers);
    }

    private function clearAuthSession(): void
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
