<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\MyBankApi;
use Illuminate\Http\Request;

class ClientsController extends Controller
{
    private const MARITAL_OPTIONS = ['SOLTERO', 'CASADO', 'UNION LIBRE', 'VIUDO', 'DIVORCIADO'];

    private function validationRules(): array
    {
        return [
            'full_name'                => ['required', 'string', 'min:3', 'max:150'],
            'phone'                    => ['required', 'digits:10'],
            'address'                  => ['required', 'string', 'min:3', 'max:255'],
            'marital_status'           => ['required', 'in:' . implode(',', self::MARITAL_OPTIONS)],
            'spouse_full_name'         => ['nullable', 'string', 'max:150'],
            'birth_date'               => ['nullable', 'date', 'before_or_equal:' . now()->subYears(18)->format('Y-m-d')],
            'occupation'               => ['nullable', 'string', 'max:100'],
            'monthly_income'           => ['nullable', 'numeric', 'min:0'],
            'guarantor_full_name'      => ['required', 'string', 'min:3', 'max:150'],
            'guarantor_address'        => ['required', 'string', 'min:3', 'max:255'],
            'guarantor_phone'          => ['required', 'digits:10'],
            'guarantor_marital_status' => ['required', 'in:' . implode(',', self::MARITAL_OPTIONS)],
        ];
    }

    private function validationMessages(): array
    {
        return [
            'full_name.required'                => 'El nombre completo del cliente es obligatorio.',
            'full_name.min'                     => 'El nombre completo del cliente debe tener al menos 3 caracteres.',
            'full_name.max'                     => 'El nombre completo no puede exceder 150 caracteres.',
            'phone.required'                    => 'El teléfono del cliente es obligatorio.',
            'phone.digits'                      => 'El teléfono del cliente debe tener exactamente 10 dígitos numéricos.',
            'address.required'                  => 'La dirección del cliente es obligatoria.',
            'address.min'                       => 'La dirección del cliente debe tener al menos 3 caracteres.',
            'marital_status.required'           => 'Debes seleccionar el estado civil del cliente.',
            'marital_status.in'                 => 'El estado civil seleccionado no es válido.',
            'birth_date.date'                   => 'La fecha de nacimiento no tiene un formato válido.',
            'birth_date.before_or_equal'        => 'El cliente debe ser mayor de 18 años.',
            'monthly_income.numeric'            => 'El ingreso mensual debe ser un valor numérico.',
            'monthly_income.min'                => 'El ingreso mensual no puede ser negativo.',
            'guarantor_full_name.required'      => 'El nombre completo del aval es obligatorio.',
            'guarantor_full_name.min'           => 'El nombre completo del aval debe tener al menos 3 caracteres.',
            'guarantor_address.required'        => 'La dirección del aval es obligatoria.',
            'guarantor_address.min'             => 'La dirección del aval debe tener al menos 3 caracteres.',
            'guarantor_phone.required'          => 'El teléfono del aval es obligatorio.',
            'guarantor_phone.digits'            => 'El teléfono del aval debe tener exactamente 10 dígitos numéricos.',
            'guarantor_marital_status.required' => 'Debes seleccionar el estado civil del aval.',
            'guarantor_marital_status.in'       => 'El estado civil del aval no es válido.',
        ];
    }

    public function index(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida. Inicia sesión de nuevo.']);
        }

        // 1 sola llamada HTTP consolidada para clientes + cobradores
        $resp = $api->clientsOverview($accessToken, 0, 1000);
        $error = null;
        $clients = [];
        $collectors = [];

        if (!$resp['ok']) {
            $error = $api->errorMessage($resp, 'No se pudo cargar la lista de clientes.');
        } else {
            $clients = is_array($resp['data']['clients'] ?? null) ? $resp['data']['clients'] : [];
            $collectors = is_array($resp['data']['collectors'] ?? null) ? $resp['data']['collectors'] : [];
        }

        return view('auth.clients.index', [
            'clients'        => $clients,
            'collectors'     => $collectors,
            'error'          => $error,
            'maritalOptions' => self::MARITAL_OPTIONS,
        ]);
    }

    public function show(int $clientId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $dashRes = $api->clientDashboard($accessToken, $clientId);
        if (!$dashRes['ok']) {
            return redirect()->route('clients.index')
                ->withErrors(['client' => $api->errorMessage($dashRes, 'No se pudo acceder al cliente solicitado.')]);
        }

        $dash = $dashRes['data'];
        $client = is_array($dash['client'] ?? null) ? $dash['client'] : [];

        // Garantizar que los datos del aval estén normalizados tanto en sub-objeto como en llaves planas
        $g = is_array($client['guarantor'] ?? null) ? $client['guarantor'] : [];
        $client['guarantor'] = [
            'id'             => $g['id'] ?? null,
            'full_name'      => $g['full_name']      ?? ($client['guarantor_full_name']      ?? null),
            'phone'          => $g['phone']          ?? ($client['guarantor_phone']          ?? null),
            'address'        => $g['address']        ?? ($client['guarantor_address']        ?? null),
            'marital_status' => $g['marital_status'] ?? ($client['guarantor_marital_status'] ?? null),
        ];

        $dashLoans = is_array($dash['loans'] ?? null) ? $dash['loans'] : [];
        $activeLoan = null;
        $activeSummary = null;
        $allLoans = [];

        foreach ($dashLoans as $item) {
            if (!empty($item['loan']) && is_array($item['loan'])) {
                $allLoans[] = $item['loan'];
                $st = $item['loan']['status'] ?? '';
                if ($activeLoan === null && in_array($st, ['ACTIVE', 'LATE'], true)) {
                    $activeLoan = $item['loan'];
                    $activeSummary = $item['summary'] ?? null;
                }
            }
        }

        usort($allLoans, fn ($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));

        return view('auth.clients.show', [
            'client'         => $client,
            'guarantor'      => $client['guarantor'],
            'activeLoan'     => $activeLoan,
            'activeSummary'  => $activeSummary,
            'allLoans'       => $allLoans,
            'maritalOptions' => self::MARITAL_OPTIONS,
        ]);
    }

    public function store(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate($this->validationRules(), $this->validationMessages());
        $resp = $api->createClient($accessToken, $data);

        if (!$resp['ok']) {
            $msg = $api->errorMessage($resp, 'No se pudo registrar el cliente.');
            $errorsBag = ['client_create' => $msg];
            $isGuarantorErr = stripos($msg, 'aval') !== false || stripos($msg, 'guarantor') !== false;
            if (stripos($msg, 'nombre') !== false || stripos($msg, 'full_name') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_full_name' : 'full_name'] = $msg;
            }
            if (stripos($msg, 'teléfono') !== false || stripos($msg, 'telefono') !== false || stripos($msg, 'phone') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_phone' : 'phone'] = $msg;
            }
            if (stripos($msg, 'dirección') !== false || stripos($msg, 'direccion') !== false || stripos($msg, 'address') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_address' : 'address'] = $msg;
            }
            if (stripos($msg, 'estado civil') !== false || stripos($msg, 'marital') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_marital_status' : 'marital_status'] = $msg;
            }
            return back()->withInput()->withErrors($errorsBag);
        }

        $newClientId = $resp['data']['id'] ?? null;
        $newClientName = $resp['data']['full_name'] ?? 'N/A';

        AuditLog::record(
            'clients',
            'create',
            "Registró nuevo cliente: {$newClientName}",
            ['new_client_id' => $newClientId, 'client_number' => $resp['data']['client_number'] ?? null],
            $newClientId,
            'client'
        );

        return redirect()
            ->route('clients.index')
            ->with('success', "Cliente '{$newClientName}' registrado correctamente.");
    }

    public function update(int $clientId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate($this->validationRules(), $this->validationMessages());

        // Instantánea previa para registrar en auditoría el cambio campo por campo (antes → después)
        $before = [];
        $prevRes = $api->clientDashboard($accessToken, $clientId);
        if ($prevRes['ok'] && is_array($prevRes['data']['client'] ?? null)) {
            $before = $prevRes['data']['client'];
            $g = is_array($before['guarantor'] ?? null) ? $before['guarantor'] : [];
            $before['guarantor_full_name']      = $g['full_name']      ?? ($before['guarantor_full_name'] ?? null);
            $before['guarantor_phone']          = $g['phone']          ?? ($before['guarantor_phone'] ?? null);
            $before['guarantor_address']        = $g['address']        ?? ($before['guarantor_address'] ?? null);
            $before['guarantor_marital_status'] = $g['marital_status'] ?? ($before['guarantor_marital_status'] ?? null);
        }

        $resp = $api->updateClient($accessToken, $clientId, $data);

        if (!$resp['ok']) {
            $msg = $api->errorMessage($resp, 'No se pudo actualizar el cliente.');
            $errorsBag = ['client_update' => $msg];
            $isGuarantorErr = stripos($msg, 'aval') !== false || stripos($msg, 'guarantor') !== false;
            if (stripos($msg, 'nombre') !== false || stripos($msg, 'full_name') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_full_name' : 'full_name'] = $msg;
            }
            if (stripos($msg, 'teléfono') !== false || stripos($msg, 'telefono') !== false || stripos($msg, 'phone') !== false) {
                $errorsBag[$isGuarantorErr ? 'guarantor_phone' : 'phone'] = $msg;
            }
            return back()->withInput()->withErrors($errorsBag);
        }

        $updatedName = $resp['data']['full_name'] ?? 'N/A';

        $changes = [];
        if (!empty($before)) {
            $norm = static function ($v): string {
                if ($v === null) {
                    return '';
                }
                if (is_numeric($v)) {
                    return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
                }
                return mb_strtoupper(trim((string) $v));
            };
            foreach ($data as $field => $newVal) {
                $oldVal = $before[$field] ?? null;
                if ($field === 'birth_date' && $oldVal) {
                    $oldVal = substr((string) $oldVal, 0, 10);
                }
                if ($norm($oldVal) !== $norm($newVal)) {
                    $changes[$field] = ['old' => $oldVal, 'new' => $newVal];
                }
            }
        }

        AuditLog::record(
            'clients',
            'update',
            "Actualizó datos del cliente: {$updatedName}" . (count($changes) ? ' (' . count($changes) . ' campo(s) modificado(s))' : ''),
            ['client_id' => $clientId, 'client_name' => $updatedName, 'changes' => $changes],
            $clientId,
            'client'
        );

        if ($request->input('_redirect_to') === 'show') {
            return redirect()
                ->route('clients.show', ['clientId' => $clientId])
                ->with('success', 'Datos del cliente y aval actualizados correctamente.');
        }

        return redirect()->route('clients.index')->with('success', 'Cliente actualizado correctamente.');
    }

    public function destroy(int $clientId, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $resp = $api->deleteClient($accessToken, $clientId);

        if (!$resp['ok']) {
            return back()->withErrors([
                'client_delete' => $api->errorMessage($resp, 'No se pudo eliminar el cliente.'),
            ]);
        }

        AuditLog::record('clients', 'delete', "Eliminó cliente ID #{$clientId}", [], $clientId, 'client');

        return redirect()->route('clients.index')->with('success', 'Cliente eliminado correctamente.');
    }

    public function assign(int $clientId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
        ], [
            'user_id.required' => 'Debes seleccionar un cobrador.',
            'user_id.integer'  => 'El cobrador seleccionado no es válido.',
            'user_id.min'      => 'El cobrador seleccionado no es válido.',
        ]);

        $resp = $api->assignClient($accessToken, $clientId, (int) $data['user_id']);

        if (!$resp['ok']) {
            return back()->withErrors([
                'client_assign' => $api->errorMessage($resp, 'No se pudo asignar el cliente al cobrador.'),
            ]);
        }

        AuditLog::record(
            'clients',
            'assign',
            "Asignó cliente ID #{$clientId} al cobrador ID #{$data['user_id']}",
            ['client_id' => $clientId, 'user_id' => (int) $data['user_id']],
            $clientId,
            'client'
        );

        return redirect()->route('clients.index')->with('success', 'Cliente asignado al cobrador correctamente.');
    }
}
