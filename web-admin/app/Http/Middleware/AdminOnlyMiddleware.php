<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AdminOnlyMiddleware
{
    /**
     * Valida estrictamente que la sesión autenticada contra FastAPI tenga rol ADMIN.
     */
    public function handle(Request $request, Closure $next)
    {
        $sessionUser = session('mybank_user');
        $role = is_array($sessionUser) ? strtoupper((string) ($sessionUser['role'] ?? '')) : '';

        if ($role === 'ADMIN') {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['error' => 'Solo administradores pueden realizar esta acción.'], 403);
        }

        abort(403, 'Solo administradores pueden realizar esta acción.');
    }
}
