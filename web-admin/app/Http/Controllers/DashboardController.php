<?php

namespace App\Http\Controllers;

use App\Services\MyBankApi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request, MyBankApi $api)
    {
        $rawDate = (string) $request->query('date', '');
        if ($rawDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            try {
                $date = Carbon::createFromFormat('Y-m-d', $rawDate)->format('Y-m-d');
            } catch (\Throwable) {
                $date = Carbon::now()->format('Y-m-d');
            }
        } else {
            $date = Carbon::now()->format('Y-m-d');
        }

        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors([
                'login' => 'Sesión inválida. Inicia sesión de nuevo.',
            ]);
        }

        // 1 sola petición HTTP consolidada en lugar de 2 + N llamadas secuenciales
        $res = $api->dashboardReport($accessToken, $date);
        $error = null;
        $daily = null;
        $items = [];
        $activeCollectors = 0;

        if (!$res['ok']) {
            $error = $api->errorMessage($res, 'No se pudo cargar la información del dashboard.');
        } else {
            $payload = $res['data'];
            $daily = $payload['daily'] ?? null;
            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $activeCollectors = (int) ($payload['active_collectors'] ?? count($items));
        }

        return view('auth.dashboard.index', [
            'me'               => session('mybank_user'),
            'date'             => $date,
            'daily'            => $daily,
            'items'            => $items,
            'activeCollectors' => $activeCollectors,
            'error'            => $error,
        ]);
    }
}
