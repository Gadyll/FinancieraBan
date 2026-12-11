<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\MyBankApi;
use Illuminate\Http\Request;

class UsersController extends Controller
{
    public function index(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $error = null;
        $users = [];
        $res = $api->users($accessToken);

        if (!$res['ok']) {
            $error = $api->errorMessage($res, 'No se pudieron cargar los usuarios.');
        } else {
            $users = is_array($res['data']) ? $res['data'] : [];
        }

        return view('auth.users.index', [
            'users'         => $users,
            'error'         => $error,
            'clearUserForm' => (bool) session('clear_user_form', false),
        ]);
    }

    public function store(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50'],
            'email'    => ['required', 'email', 'max:120'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:128',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'regex:/[^A-Za-z0-9]/',
            ],
        ], [
            'username.required' => 'El username es obligatorio.',
            'email.required'    => 'El correo es obligatorio.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.regex'    => 'La contraseña debe incluir mayúscula, número y carácter especial.',
        ]);

        $payload = [
            'username' => trim($validated['username']),
            'email'    => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'role'     => 'USER',
        ];

        $res = $api->createUser($accessToken, $payload);

        if (!$res['ok']) {
            $msg = $api->errorMessage($res, 'No se pudo registrar el cobrador.');
            return redirect()
                ->route('users.index')
                ->withErrors(['users' => $msg])
                ->withInput($request->only('username', 'email'));
        }

        $newUser = $res['data'];
        AuditLog::record(
            'users',
            'create',
            "Creó nuevo cobrador: {$payload['username']}",
            ['username' => $payload['username'], 'email' => $payload['email']],
            $newUser['id'] ?? null,
            'user'
        );

        return redirect()
            ->route('users.index')
            ->with('ok', 'Cobrador creado correctamente.')
            ->with('clear_user_form', true);
    }

    public function update(Request $request, int $userId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50'],
            'email'    => ['required', 'email', 'max:120'],
        ], [
            'username.required' => 'El username es obligatorio.',
            'username.min'      => 'El username debe tener al menos 3 caracteres.',
            'email.required'    => 'El correo electrónico es obligatorio.',
            'email.email'       => 'Ingresa un correo electrónico válido.',
        ]);

        $payload = [
            'username' => trim($validated['username']),
            'email'    => strtolower(trim($validated['email'])),
        ];

        $res = $api->updateUser($accessToken, $userId, $payload);

        if (!$res['ok']) {
            return redirect()
                ->route('users.index')
                ->withErrors(['users' => $api->errorMessage($res, 'No se pudo actualizar el cobrador.')]);
        }

        AuditLog::record(
            'users',
            'update',
            "Actualizó datos del cobrador ID #{$userId} ({$payload['username']})",
            ['user_id' => $userId, 'username' => $payload['username'], 'email' => $payload['email']],
            $userId,
            'user'
        );

        return redirect()
            ->route('users.index')
            ->with('ok', "Datos del cobrador '{$payload['username']}' actualizados correctamente.");
    }

    public function toggleActive(int $userId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $res = $api->toggleUserActive($accessToken, $userId);

        if (!$res['ok']) {
            return redirect()
                ->route('users.index')
                ->withErrors(['users' => $api->errorMessage($res, 'No se pudo actualizar el estado del usuario.')]);
        }

        $newStatus = $res['data']['is_active'] ?? null;
        AuditLog::record(
            'users',
            'toggle',
            "Cambió estado del cobrador ID #{$userId} a " . ($newStatus ? 'ACTIVO' : 'INACTIVO'),
            ['user_id' => $userId, 'new_status' => $newStatus ? 'active' : 'inactive'],
            $userId,
            'user'
        );

        return redirect()->route('users.index')->with('ok', 'Estado actualizado.');
    }

    public function destroy(int $userId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $res = $api->deleteUser($accessToken, $userId);

        if (!$res['ok']) {
            return redirect()
                ->route('users.index')
                ->withErrors(['users' => $api->errorMessage($res, 'No se pudo eliminar el cobrador.')]);
        }

        AuditLog::record('users', 'delete', "Eliminó cobrador ID #{$userId}", ['user_id' => $userId], $userId, 'user');

        return redirect()->route('users.index')->with('ok', 'Cobrador eliminado definitivamente.');
    }

    public function resetPassword(Request $request, int $userId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $validated = $request->validate([
            'new_password' => [
                'required',
                'string',
                'min:8',
                'max:128',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'regex:/[^A-Za-z0-9]/',
            ],
        ], [
            'new_password.required' => 'Debes ingresar una contraseña.',
            'new_password.min'      => 'La contraseña debe tener mínimo 8 caracteres.',
            'new_password.regex'    => 'La contraseña debe incluir mayúscula, número y un carácter especial.',
        ]);

        $res = $api->resetUserPassword($accessToken, $userId, $validated['new_password']);

        if (!$res['ok']) {
            return redirect()
                ->route('users.index')
                ->withErrors(['users' => $api->errorMessage($res, 'No se pudo actualizar la contraseña.')]);
        }

        AuditLog::record(
            'users',
            'reset_password',
            "Actualizó contraseña del cobrador ID #{$userId}",
            ['user_id' => $userId],
            $userId,
            'user'
        );

        return redirect()
            ->route('users.index')
            ->with('ok', 'Contraseña actualizada. Las sesiones anteriores del cobrador fueron cerradas.');
    }
}
