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
        return view('auth.login');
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

        // Regenerar ID de sesión para prevenir Session Fixation
        $request->session()->regenerate();

        session([
            'mybank_access_token'     => $access,
            'mybank_refresh_token'    => $refresh,
            'mybank_token_expires_at' => $api->jwtExp($access),
            'mybank_user'             => $me['data'],
            'mybank_user_token_hash'  => substr($access, -16),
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

    public function logout(Request $request)
    {
        AuditLog::record('auth', 'logout', 'Cerró sesión en el panel web');

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
