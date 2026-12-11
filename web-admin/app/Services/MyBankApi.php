<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MyBankApi
{
    private const READ_CACHE_TTL_SECONDS = 8;
    private const CACHE_GEN_KEY = 'mybank_api_cache_gen';

    private string $baseUrl;
    private static ?\GuzzleHttp\Client $guzzle = null;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?: (string) config('mybank_api.base_url', ''), '/');

        if ($this->baseUrl === '') {
            $this->baseUrl = 'http://127.0.0.1:8000/api/v1';
        }
    }

    private function sharedGuzzle(): \GuzzleHttp\Client
    {
        if (self::$guzzle === null) {
            $curlOpts = [];
            if (defined('CURLOPT_TCP_NODELAY')) {
                $curlOpts[CURLOPT_TCP_NODELAY] = 1;
            }
            if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
                $curlOpts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
            }
            if (defined('CURLOPT_NOPROXY')) {
                $curlOpts[CURLOPT_NOPROXY] = '127.0.0.1,localhost';
            }

            self::$guzzle = new \GuzzleHttp\Client([
                'timeout'         => 15,
                'connect_timeout' => 3,
                'http_errors'     => false,
                'proxy'           => ['no' => ['127.0.0.1', 'localhost']],
                'headers'         => [
                    'Accept'     => 'application/json',
                    'Connection' => 'keep-alive',
                ],
                'curl'            => $curlOpts,
            ]);
        }

        return self::$guzzle;
    }

    public function invalidateCache(): void
    {
        try {
            $gen = (int) Cache::get(self::CACHE_GEN_KEY, 1);
            Cache::put(self::CACHE_GEN_KEY, $gen + 1, 86400);
        } catch (\Throwable) {
            // Ignorar si el driver de caché no está disponible aún
        }
    }

    private function shouldBypassReadCache(): bool
    {
        try {
            $req = request();
            if (!$req) {
                return false;
            }
            if ($req->boolean('refresh')) {
                return true;
            }
            // Si es navegación SPA/Turbo, permitir usar micro-caché; si el navegador hace F5/Ctrl+R, refrescar en vivo
            if ($req->headers->get('X-MyBank-Turbo') === '1') {
                return $req->headers->get('X-MyBank-Revalidate') === '1';
            }
            $cc = strtolower((string) $req->headers->get('Cache-Control', ''));
            return str_contains($cc, 'no-cache') || str_contains($cc, 'max-age=0');
        } catch (\Throwable) {
            return false;
        }
    }

    private function cachedGet(string $accessToken, string $endpoint, array $query = [], int $ttl = self::READ_CACHE_TTL_SECONDS): array
    {
        $fetcher = fn () => $this->send(
            fn () => empty($query)
                ? $this->client($accessToken)->get($this->baseUrl . $endpoint)
                : $this->client($accessToken)->get($this->baseUrl . $endpoint, $query)
        );

        if ($ttl <= 0 || $this->shouldBypassReadCache()) {
            return $fetcher();
        }

        try {
            $gen = (int) Cache::get(self::CACHE_GEN_KEY, 1);
            $userScope = substr(hash('sha256', $accessToken), 0, 16);
            $cacheKey = 'myb_api_v' . $gen . '_' . $userScope . '_' . md5($endpoint . '?' . http_build_query($query));

            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ($cached['ok'] ?? false) === true) {
                return $cached;
            }

            $fresh = $fetcher();
            if ($fresh['ok'] ?? false) {
                Cache::put($cacheKey, $fresh, $ttl);
            }
            return $fresh;
        } catch (\Throwable) {
            return $fetcher();
        }
    }

    private function mutate(callable $callback): array
    {
        $res = $this->send($callback);
        if ($res['ok'] ?? false) {
            $this->invalidateCache();
        }
        return $res;
    }

    // =========================
    // CORE REQUEST & HELPERS
    // =========================

    private function send(callable $callback): array
    {
        try {
            $response = $callback();
        } catch (\Throwable $e) {
            Log::error('MyBankApi error de conexión: ' . $e->getMessage());
            return [
                'ok' => false,
                'status' => 503,
                'data' => [
                    'detail' => 'No fue posible comunicarse con el servidor financiero. Verifica que el servicio API esté activo.',
                ],
            ];
        }

        $data = $response->json();
        if (!is_array($data)) {
            $detail = 'Respuesta inesperada del servidor financiero (HTTP ' . $response->status() . ').';
            $data = ['detail' => $detail, 'error' => $detail];
        }

        return [
            'ok' => !$response->failed(),
            'status' => $response->status(),
            'data' => $data,
        ];
    }

    private function client(?string $accessToken = null)
    {
        $req = Http::setClient($this->sharedGuzzle())->acceptJson();
        if ($accessToken) {
            $req = $req->withToken($accessToken);
        }
        return $req;
    }

    /**
     * Extrae un mensaje de error limpio y legible para el usuario sin exponer JSON crudo.
     */
    public function errorMessage(array $res, string $fallback = 'No se pudo completar la operación.'): string
    {
        $data = $res['data'] ?? null;
        if (!is_array($data)) {
            return $fallback;
        }

        $detail = $data['detail'] ?? $data['error'] ?? $data['message'] ?? null;

        if (is_array($detail)) {
            $msgs = [];
            foreach ($detail as $item) {
                if (is_array($item) && !empty($item['msg'])) {
                    $msgs[] = preg_replace('/^Value error,\s*/i', '', (string) $item['msg']);
                } elseif (is_string($item)) {
                    $msgs[] = $item;
                }
            }
            if (!empty($msgs)) {
                return implode(' ', $msgs);
            }
            return $fallback;
        }

        if (is_string($detail) && trim($detail) !== '') {
            return trim($detail);
        }

        return $fallback;
    }

    public function jwtClaims(string $jwt): ?array
    {
        try {
            $parts = explode('.', $jwt);
            if (count($parts) < 2) {
                return null;
            }

            $payload = strtr($parts[1], '-_', '+/');
            $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);

            $json = base64_decode($payload, true);
            if ($json === false) {
                return null;
            }
            $data = json_decode($json, true);

            return is_array($data) ? $data : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function jwtExp(string $jwt): ?int
    {
        $claims = $this->jwtClaims($jwt);
        if (!is_array($claims) || !isset($claims['exp'])) {
            return null;
        }

        return (int) $claims['exp'];
    }

    // =========================
    // AUTH
    // =========================

    public function login(string $username, string $password): array
    {
        return $this->send(fn () => $this->client()->post($this->baseUrl . '/auth/web-login', [
            'username' => $username,
            'password' => $password,
        ]));
    }

    public function refresh(string $refreshToken): array
    {
        return $this->send(fn () => $this->client()->post($this->baseUrl . '/auth/refresh', [
            'refresh_token' => $refreshToken,
        ]));
    }

    public function me(string $accessToken): array
    {
        return $this->send(fn () => $this->client($accessToken)->get($this->baseUrl . '/auth/me'));
    }

    public function adminCheck(string $accessToken): array
    {
        return $this->send(fn () => $this->client($accessToken)->get($this->baseUrl . '/auth/admin-check'));
    }

    // =========================
    // REPORTS
    // =========================

    public function dashboardReport(string $accessToken, string $date): array
    {
        return $this->cachedGet($accessToken, '/reports/dashboard', ['date' => $date]);
    }

    public function dailyReport(string $accessToken, string $date): array
    {
        return $this->cachedGet($accessToken, '/reports/daily', ['date' => $date]);
    }

    public function dailyByUser(string $accessToken, string $date): array
    {
        return $this->cachedGet($accessToken, '/reports/daily/by-user', ['date' => $date]);
    }

    public function collectorDetail(string $accessToken, string $date, int $userId): array
    {
        return $this->cachedGet($accessToken, '/reports/daily/by-user/detail', [
            'date'    => $date,
            'user_id' => $userId,
        ]);
    }

    // =========================
    // USERS
    // =========================

    public function users(string $accessToken, int $skip = 0, int $limit = 200): array
    {
        return $this->cachedGet($accessToken, '/users', [
            'skip' => $skip,
            'limit' => $limit,
        ]);
    }

    public function createUser(string $accessToken, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . '/users', $payload));
    }

    public function updateUser(string $accessToken, int $userId, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->patch($this->baseUrl . "/users/{$userId}", $payload));
    }

    public function deleteUser(string $accessToken, int $userId): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->delete($this->baseUrl . "/users/{$userId}"));
    }

    public function toggleUserActive(string $accessToken, int $userId): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->patch($this->baseUrl . "/users/{$userId}/toggle-active"));
    }

    public function resetUserPassword(string $accessToken, int $userId, string $newPassword): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . "/users/{$userId}/reset-password", [
            'new_password' => $newPassword,
        ]));
    }

    // =========================
    // CLIENTS
    // =========================

    public function clientsOverview(string $accessToken, int $skip = 0, int $limit = 1000): array
    {
        return $this->cachedGet($accessToken, '/clients/overview', [
            'skip' => $skip,
            'limit' => $limit,
        ]);
    }

    public function clientsLookup(string $accessToken): array
    {
        return $this->cachedGet($accessToken, '/clients/lookup');
    }

    public function clients(string $accessToken, int $skip = 0, int $limit = 1000): array
    {
        return $this->cachedGet($accessToken, '/clients', [
            'skip' => $skip,
            'limit' => $limit,
        ]);
    }

    public function createClient(string $accessToken, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . '/clients', $payload));
    }

    public function updateClient(string $accessToken, int $clientId, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->patch($this->baseUrl . "/clients/{$clientId}", $payload));
    }

    public function deleteClient(string $accessToken, int $clientId): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->delete($this->baseUrl . "/clients/{$clientId}"));
    }

    public function assignClient(string $accessToken, int $clientId, int $userId): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . "/clients/{$clientId}/assign", [
            'user_id' => $userId,
        ]));
    }

    public function clientLoans(string $accessToken, int $clientId): array
    {
        return $this->cachedGet($accessToken, "/clients/{$clientId}/loans");
    }

    public function clientDashboard(string $accessToken, int $clientId): array
    {
        return $this->cachedGet($accessToken, "/clients/{$clientId}/dashboard");
    }

    // =========================
    // LOANS & SURCHARGES
    // =========================

    public function loanSummary(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/loans/{$loanId}/summary");
    }

    public function createLoan(string $accessToken, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . '/loans', $payload));
    }

    public function listLoans(string $accessToken, int $skip = 0, int $limit = 1000): array
    {
        return $this->cachedGet($accessToken, '/loans', [
            'skip' => $skip,
            'limit' => $limit,
        ]);
    }

    public function getLoan(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/loans/{$loanId}");
    }

    public function getLoanFull(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/loans/{$loanId}/full");
    }

    public function getLoanSchedule(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/loans/{$loanId}/schedule");
    }

    public function createSurcharge(string $accessToken, int $loanId, float $amount, ?string $reason = null): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . "/loans/{$loanId}/surcharge", [
            'amount' => $amount,
            'reason' => $reason,
        ]));
    }

    public function listSurcharges(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/loans/{$loanId}/surcharges");
    }

    public function paySurcharge(string $accessToken, int $loanId, int $surchargeId): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . "/loans/{$loanId}/surcharges/{$surchargeId}/pay"));
    }

    // =========================
    // PAYMENTS
    // =========================

    public function createPayment(string $accessToken, array $payload): array
    {
        return $this->mutate(fn () => $this->client($accessToken)->post($this->baseUrl . '/payments', $payload));
    }

    public function listPaymentsByLoan(string $accessToken, int $loanId): array
    {
        return $this->cachedGet($accessToken, "/payments/by-loan/{$loanId}");
    }

    public function listPaymentsByClient(string $accessToken, int $clientId): array
    {
        return $this->cachedGet($accessToken, "/payments/by-client/{$clientId}");
    }

    // =========================
    // TICKETS (PDF BINARIO)
    // =========================

    public function downloadTicketPdf(string $accessToken, string $ticketNumber, bool $refresh = true): array
    {
        try {
            $resp = Http::setClient($this->sharedGuzzle())
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/pdf'])
                ->get($this->baseUrl . '/tickets/' . rawurlencode($ticketNumber) . '/pdf', [
                    'refresh' => $refresh ? 'true' : 'false',
                ]);

            if ($resp->failed()) {
                $errData = $resp->json();
                return [
                    'ok'     => false,
                    'status' => $resp->status(),
                    'data'   => is_array($errData) ? $errData : ['detail' => 'No se pudo generar el PDF del ticket.'],
                ];
            }

            return [
                'ok'      => true,
                'status'  => 200,
                'content' => $resp->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('MyBankApi::downloadTicketPdf error: ' . $e->getMessage());
            return [
                'ok'     => false,
                'status' => 503,
                'data'   => ['detail' => 'No fue posible descargar el PDF del comprobante.'],
            ];
        }
    }
}
