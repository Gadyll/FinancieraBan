@extends('layouts.app')
@section('title', 'Historial de Auditoría — MYBANK Admin')

@push('styles')
<style>
/* ── Filtros de Auditoría ── */
.audit-filter-card {
    padding: 1.15rem 1.25rem;
    margin-bottom: 1.25rem;
}
.audit-filter-grid {
    display: grid;
    grid-template-columns: 1.4fr repeat(4, minmax(0, 1fr)) auto;
    gap: .75rem;
    align-items: end;
}
.audit-filter-Grid-dates {
    display: contents;
}
.audit-filter-actions {
    display: flex;
    gap: .45rem;
    align-items: center;
}
.audit-filter-card .field {
    margin-bottom: 0;
}
.audit-filter-card .field-input,
.audit-filter-card .field-select {
    padding: .58rem .85rem;
    font-size: .88rem;
}

/* ── Insignias semánticas de Módulo y Acción ── */
.aud-mod {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .24rem .62rem;
    border-radius: 8px;
    font-size: .75rem;
    font-weight: 800;
    letter-spacing: .02em;
    white-space: nowrap;
}
.aud-mod--clients  { background: rgba(26,111,207,.10);  color: #155db1; border: 1px solid rgba(26,111,207,.20); }
.aud-mod--loans    { background: rgba(13,184,138,.10);  color: #098564; border: 1px solid rgba(13,184,138,.22); }
.aud-mod--payments { background: rgba(124,58,237,.10);  color: #6d28d9; border: 1px solid rgba(124,58,237,.20); }
.aud-mod--users    { background: rgba(245,138,0,.11);   color: #c26a00; border: 1px solid rgba(245,138,0,.24); }
.aud-mod--auth     { background: rgba(100,116,139,.11); color: #475569; border: 1px solid rgba(100,116,139,.22); }

.aud-act {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .26rem .65rem;
    border-radius: 999px;
    font-size: .76rem;
    font-weight: 800;
    white-space: nowrap;
}
.aud-act--green  { background: rgba(16,185,129,.12); color: #047857; border: 1px solid rgba(16,185,129,.26); }
.aud-act--blue   { background: rgba(26,111,207,.11); color: #155db1; border: 1px solid rgba(26,111,207,.24); }
.aud-act--red    { background: rgba(224,58,58,.11);  color: #b91c1c; border: 1px solid rgba(224,58,58,.25); }
.aud-act--orange { background: rgba(245,138,0,.12);  color: #b45309; border: 1px solid rgba(245,138,0,.26); }
.aud-act--purple { background: rgba(124,58,237,.11); color: #6d28d9; border: 1px solid rgba(124,58,237,.24); }
.aud-act--gray   { background: rgba(100,116,139,.11);color: #475569; border: 1px solid rgba(100,116,139,.22); }

/* ── Quién (Usuario + Rol) ── */
.aud-who {
    display: flex;
    align-items: center;
    gap: .6rem;
    min-width: 0;
}
.aud-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 900;
    font-size: .85rem;
    flex-shrink: 0;
}
.aud-avatar--admin {
    background: linear-gradient(135deg, rgba(245,158,11,.20), rgba(245,138,0,.12));
    color: #b45309;
    border: 1.5px solid rgba(245,158,11,.40);
}
.aud-avatar--user {
    background: linear-gradient(135deg, rgba(13,184,138,.18), rgba(26,111,207,.10));
    color: #0b9272;
    border: 1.5px solid rgba(13,184,138,.35);
}
.aud-username {
    font-weight: 800;
    font-size: .89rem;
    color: var(--text);
    line-height: 1.2;
    word-break: break-word;
}
.aud-role-tag {
    display: inline-block;
    margin-top: .15rem;
    padding: 1px 7px;
    border-radius: 999px;
    font-size: .68rem;
    font-weight: 800;
    letter-spacing: .04em;
}
.aud-role-tag--admin { background: rgba(245,158,11,.16); color: #b45309; border: 1px solid rgba(245,158,11,.35); }
.aud-role-tag--user  { background: rgba(13,184,138,.14); color: #098564; border: 1px solid rgba(13,184,138,.30); }

/* ── Chips de registro afectado y metadatos legibles ── */
.aud-subject-chip {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .18rem .55rem;
    border-radius: 7px;
    font-size: .76rem;
    font-weight: 700;
    background: #f4f8ff;
    border: 1px solid rgba(26,111,207,.18);
    color: var(--blue);
    text-decoration: none;
    transition: background .15s;
}
a.aud-subject-chip:hover {
    background: rgba(26,111,207,.12);
}
.aud-meta-pills {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    margin-top: .4rem;
}
.aud-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: .28rem;
    padding: .16rem .52rem;
    border-radius: 6px;
    background: #f8fafc;
    border: 1px solid rgba(15,23,42,.08);
    font-size: .75rem;
    color: var(--text-2);
}
.aud-meta-pill strong {
    color: var(--text);
    font-weight: 700;
}

/* ── Desglose Antes vs Después (Diff) ── */
.aud-diff-list {
    display: flex;
    flex-direction: column;
    gap: .55rem;
}
.aud-diff-card {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .7rem .85rem;
    background: #fafcff;
}
.aud-diff-field {
    font-size: .75rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--muted);
    margin-bottom: .4rem;
}
.aud-diff-values {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    gap: .5rem;
    align-items: center;
}
.aud-val-old {
    padding: .4rem .6rem;
    border-radius: 8px;
    background: rgba(224,58,58,.08);
    border: 1px solid rgba(224,58,58,.22);
    color: #991b1b;
    font-size: .83rem;
    font-weight: 600;
    text-decoration: line-through;
    word-break: break-word;
}
.aud-val-new {
    padding: .4rem .6rem;
    border-radius: 8px;
    background: rgba(13,184,138,.10);
    border: 1px solid rgba(13,184,138,.28);
    color: #065f46;
    font-size: .83rem;
    font-weight: 700;
    word-break: break-word;
}

/* ── Vista adaptable: Tabla en Escritorio, Tarjetas Escaneables en Móvil ── */
.audit-mobile-list {
    display: none;
}
.audit-mobile-card {
    padding: 1rem;
    border-bottom: 1px solid var(--line);
    display: flex;
    flex-direction: column;
    gap: .65rem;
}
.audit-mobile-card:last-child {
    border-bottom: 0;
}

/* Paginación */
.audit-pagination {
    padding: .95rem 1.25rem;
    border-top: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .75rem;
    flex-wrap: wrap;
    font-size: .85rem;
    color: var(--muted);
    background: #fafcff;
}

@media (max-width: 1060px) {
    .audit-filter-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 860px) {
    .audit-desktop-table {
        display: none;
    }
    .audit-mobile-list {
        display: block;
    }
}
@media (max-width: 640px) {
    .audit-filter-card {
        padding: .95rem;
    }
    .audit-filter-grid {
        grid-template-columns: 1fr 1fr;
        gap: .6rem;
    }
    .audit-filter-search,
    .audit-filter-actions {
        grid-column: 1 / -1;
    }
    .audit-filter-actions .btn {
        flex: 1;
        justify-content: center;
    }
    .aud-diff-values {
        grid-template-columns: 1fr;
    }
    .aud-diff-arrow {
        display: none;
    }
    .audit-pagination {
        flex-direction: column;
        align-items: stretch;
        text-align: center;
    }
    .audit-pagination-btns {
        display: flex;
        gap: .5rem;
        width: 100%;
    }
    .audit-pagination-btns > * {
        flex: 1;
        justify-content: center;
        text-align: center;
    }
}
</style>
@endpush

@section('content')
@php
    $moduleMeta = [
        'clients'  => ['label' => 'Clientes',        'cls' => 'aud-mod--clients'],
        'loans'    => ['label' => 'Préstamos',       'cls' => 'aud-mod--loans'],
        'payments' => ['label' => 'Pagos y Cobros',  'cls' => 'aud-mod--payments'],
        'users'    => ['label' => 'Usuarios',        'cls' => 'aud-mod--users'],
        'auth'     => ['label' => 'Sesión y Acceso', 'cls' => 'aud-mod--auth'],
    ];

    $actionMeta = [
        'create'         => ['label' => 'Registro nuevo',       'cls' => 'aud-act--green',  'icon' => '+'],
        'update'         => ['label' => 'Edición de datos',     'cls' => 'aud-act--blue',   'icon' => '✎'],
        'delete'         => ['label' => 'Eliminación',          'cls' => 'aud-act--red',    'icon' => '✕'],
        'assign'         => ['label' => 'Asignación cobrador',  'cls' => 'aud-act--blue',   'icon' => '⇄'],
        'pay'            => ['label' => 'Cobro registrado',     'cls' => 'aud-act--green',  'icon' => '$'],
        'surcharge'      => ['label' => 'Recargo aplicado',     'cls' => 'aud-act--orange', 'icon' => '⚠'],
        'pay_surcharge'  => ['label' => 'Recargo liquidado',    'cls' => 'aud-act--green',  'icon' => '✓'],
        'toggle'         => ['label' => 'Cambio de estado',     'cls' => 'aud-act--orange', 'icon' => '⏻'],
        'reset_password' => ['label' => 'Cambio de contraseña', 'cls' => 'aud-act--purple', 'icon' => '🔑'],
        'login'          => ['label' => 'Inicio de sesión',     'cls' => 'aud-act--blue',   'icon' => '→'],
        'logout'         => ['label' => 'Cierre de sesión',     'cls' => 'aud-act--gray',   'icon' => '←'],
    ];

    $fieldLabels = [
        'full_name'                => 'Nombre completo',
        'client_name'              => 'Cliente',
        'client_number'            => 'N° Cliente',
        'new_client_id'            => 'ID Cliente',
        'client_id'                => 'ID Cliente',
        'phone'                    => 'Teléfono',
        'address'                  => 'Dirección',
        'marital_status'           => 'Estado civil',
        'spouse_full_name'         => 'Cónyuge',
        'birth_date'               => 'Fecha de nacimiento',
        'occupation'               => 'Ocupación',
        'monthly_income'           => 'Ingreso mensual',
        'guarantor_full_name'      => 'Nombre del aval',
        'guarantor_phone'          => 'Teléfono del aval',
        'guarantor_address'        => 'Dirección del aval',
        'guarantor_marital_status' => 'Estado civil del aval',
        'loan_id'                  => 'Préstamo',
        'new_loan_id'              => 'Préstamo',
        'amount'                   => 'Monto',
        'amount_paid'              => 'Monto pagado',
        'principal_amount'         => 'Capital prestado',
        'method'                   => 'Método de pago',
        'payment_method'           => 'Método de pago',
        'ticket'                   => 'Folio ticket',
        'ticket_number'            => 'Folio ticket',
        'reason'                   => 'Motivo',
        'surcharge_id'             => 'ID Recargo',
        'user_id'                  => 'ID Cobrador',
        'username'                 => 'Usuario',
        'email'                    => 'Correo',
        'role'                     => 'Rol',
        'new_status'               => 'Nuevo estado',
    ];

    $valueMap = [
        'CASH'     => 'Efectivo',
        'TRANSFER' => 'Transferencia',
        'CARD'     => 'Tarjeta',
        'OTHER'    => 'Otro',
        'active'   => 'Activo',
        'inactive' => 'Inactivo',
        'ADMIN'    => 'Administrador',
        'USER'     => 'Cobrador',
        'WEEKLY'   => 'Semanal',
        'BIWEEKLY' => 'Quincenal',
        'MONTHLY'  => 'Mensual',
        'YEARLY'   => 'Anual',
    ];

    $moneyKeys = ['amount', 'amount_paid', 'principal_amount', 'monthly_income', 'total_amount'];

    $formatPropVal = static function (string $key, $val) use ($valueMap, $moneyKeys): string {
        if ($val === null || $val === '') {
            return 'Vacío';
        }
        if (is_bool($val)) {
            return $val ? 'Sí' : 'No';
        }
        if (in_array($key, $moneyKeys, true) && is_numeric($val)) {
            return '$' . number_format((float) $val, 2);
        }
        if (in_array($key, ['loan_id', 'new_loan_id', 'client_id', 'new_client_id', 'surcharge_id', 'user_id'], true) && is_numeric($val)) {
            return '#' . $val;
        }
        $str = (string) $val;
        return $valueMap[$str] ?? $str;
    };

    $summarizeDevice = static function (?string $ua): string {
        if (!$ua) return 'No disponible';
        $os = 'Equipo';
        if (stripos($ua, 'iPhone') !== false) $os = 'iPhone (iOS)';
        elseif (stripos($ua, 'iPad') !== false) $os = 'iPad';
        elseif (stripos($ua, 'Android') !== false) $os = 'Android';
        elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
        elseif (stripos($ua, 'Mac OS') !== false) $os = 'Mac';
        elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

        $browser = 'Navegador';
        if (stripos($ua, 'Edg/') !== false) $browser = 'Edge';
        elseif (stripos($ua, 'Chrome/') !== false) $browser = 'Chrome';
        elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';
        elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';

        return "{$browser} · {$os}";
    };

    $selectedAuditAction = request('audit_action', request('action'));
    $hasActiveFilters = request()->filled('q')
        || request()->filled('module')
        || !empty($selectedAuditAction)
        || request()->filled('username')
        || request()->filled('from')
        || request()->filled('to');

    $preparedLogs = [];
    foreach ($logs as $log) {
        $modKey  = strtolower((string) ($log->module ?? 'auth'));
        $actKey  = strtolower((string) ($log->action ?? ''));
        $mInfo   = $moduleMeta[$modKey] ?? ['label' => ucfirst($modKey), 'cls' => 'aud-mod--auth'];
        $aInfo   = $actionMeta[$actKey] ?? ['label' => ucfirst(str_replace('_', ' ', $actKey)), 'cls' => 'aud-act--gray', 'icon' => '•'];

        $props   = is_array($log->properties) ? $log->properties : [];
        $changes = is_array($props['changes'] ?? null) ? $props['changes'] : [];

        // Construir píldoras legibles excluyendo sub-objetos técnicos
        $readablePills = [];
        foreach ($props as $pk => $pv) {
            if ($pk === 'changes' || is_array($pv) || $pv === null || $pv === '') continue;
            // En login no repetir "Rol: Administrador" porque ya se muestra en la columna Quién
            if ($modKey === 'auth' && $pk === 'role') continue;
            $lbl = $fieldLabels[$pk] ?? ucfirst(str_replace('_', ' ', $pk));
            $readablePills[] = [
                'label' => $lbl,
                'value' => $formatPropVal((string) $pk, $pv),
            ];
        }

        $formattedChanges = [];
        foreach ($changes as $ck => $cv) {
            if (!is_array($cv)) continue;
            $formattedChanges[] = [
                'field' => $fieldLabels[$ck] ?? ucfirst(str_replace('_', ' ', (string) $ck)),
                'old'   => $formatPropVal((string) $ck, $cv['old'] ?? null),
                'new'   => $formatPropVal((string) $ck, $cv['new'] ?? null),
            ];
        }

        // Determinar registro afectado (Sobre qué ocurrió)
        $subjType = strtolower((string) ($log->subject_type ?? ''));
        $subjId   = $log->subject_id;
        $subjectLabel = null;
        $subjectUrl   = null;

        if ($subjId) {
            if ($subjType === 'client' || $modKey === 'clients') {
                $cNum = $props['client_number'] ?? null;
                $subjectLabel = $cNum ? "Cliente {$cNum}" : "Cliente #{$subjId}";
                if ($actKey !== 'delete') {
                    $subjectUrl = route('clients.show', ['clientId' => $subjId]);
                }
            } elseif ($subjType === 'loan' || in_array($modKey, ['loans', 'payments'], true)) {
                $subjectLabel = "Préstamo #{$subjId}";
                $subjectUrl   = route('loans.show', ['loanId' => $subjId]);
            } elseif ($subjType === 'user' || $modKey === 'users') {
                $subjectLabel = "Usuario #{$subjId}";
            } else {
                $subjectLabel = "Registro #{$subjId}";
            }
        }

        $dt = \Carbon\Carbon::parse($log->created_at)->setTimezone(config('app.timezone', 'America/Mexico_City'));
        $isoUtc = \Carbon\Carbon::parse($log->created_at)->utc()->toIso8601String();
        $dateText = $dt->locale('es')->isoFormat('D MMM YYYY');
        $timeText = $dt->format('H:i:s');
        $roleUpper = strtoupper((string) ($log->user_role ?? 'USER'));
        $isAdminRole = ($roleUpper === 'ADMIN');
        $uname = $log->username ?: 'Sistema';

        $preparedLogs[] = [
            'id'           => $log->id,
            'username'     => $uname,
            'initial'      => mb_strtoupper(mb_substr($uname, 0, 1)),
            'is_admin'     => $isAdminRole,
            'role_label'   => $isAdminRole ? 'ADMIN' : 'COBRADOR',
            'mod_label'    => $mInfo['label'],
            'mod_cls'      => $mInfo['cls'],
            'act_label'    => $aInfo['label'],
            'act_cls'      => $aInfo['cls'],
            'act_icon'     => $aInfo['icon'],
            'description'  => $log->description ?: 'Sin descripción',
            'subject_label'=> $subjectLabel,
            'subject_url'  => $subjectUrl,
            'pills'        => $readablePills,
            'changes'      => $formattedChanges,
            'has_details'  => (count($formattedChanges) > 0 || count($readablePills) > 0 || !empty($log->ip_address)),
            'date_text'    => $dateText,
            'time_text'    => $timeText,
            'full_dt'      => $dt->format('d/m/Y H:i:s'),
            'iso_utc'      => $isoUtc,
            'ip'           => $log->ip_address ?: '—',
            'device'       => $summarizeDevice($log->user_agent),
        ];
    }
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <span class="breadcrumb-sep">›</span>
            Auditoría
        </div>
        <h1 class="page-title">Historial de Auditoría</h1>
        <p class="page-sub">Bitácora clara y trazable de quién hizo cada movimiento, qué cambió y cuándo ocurrió.</p>
    </div>
    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;">
        <span class="badge badge-orange" style="padding:.4rem .85rem;font-size:.82rem;">
            {{ number_format($logs->total()) }} movimiento(s)
        </span>
    </div>
</div>

{{-- ── Filtros ágiles (ruta relativa /audit y campo audit_action sin colisión DOM Clobbering) ── --}}
<form method="GET" action="{{ route('audit.index', [], false) }}" class="card audit-filter-card" id="auditFilterForm">
    <div class="audit-filter-grid">
        <div class="field audit-filter-search">
            <label class="field-label" for="filter-q">Buscar detalle o folio</label>
            <input type="text" name="q" id="filter-q" class="field-input"
                   placeholder="Ej. ANA MARIA, pago, MYB-..."
                   value="{{ request('q') }}">
        </div>

        <div class="field">
            <label class="field-label" for="filter-module">Módulo</label>
            <select name="module" id="filter-module" class="field-input field-select audit-auto-filter">
                <option value="">Todos los módulos</option>
                @foreach($modules as $m)
                    @php $mLbl = $moduleMeta[strtolower((string)$m)]['label'] ?? ucfirst((string)$m); @endphp
                    <option value="{{ $m }}" @selected(request('module') === $m)>{{ $mLbl }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label class="field-label" for="filter-action">Tipo de acción</label>
            <select name="audit_action" id="filter-action" class="field-input field-select audit-auto-filter">
                <option value="">Todas las acciones</option>
                @foreach($actions as $a)
                    @php $aLbl = $actionMeta[strtolower((string)$a)]['label'] ?? ucfirst(str_replace('_', ' ', (string)$a)); @endphp
                    <option value="{{ $a }}" @selected($selectedAuditAction === $a)>{{ $aLbl }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label class="field-label" for="filter-user">Usuario</label>
            <select name="username" id="filter-user" class="field-input field-select audit-auto-filter">
                <option value="">Todos</option>
                @foreach(($users ?? []) as $uName)
                    <option value="{{ $uName }}" @selected(request('username') === $uName)>{{ $uName }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label class="field-label" for="filter-from">Desde</label>
            <input type="date" name="from" id="filter-from" class="field-input audit-auto-filter" value="{{ request('from') }}">
        </div>

        <div class="field">
            <label class="field-label" for="filter-to">Hasta</label>
            <input type="date" name="to" id="filter-to" class="field-input audit-auto-filter" value="{{ request('to') }}">
        </div>

        <div class="audit-filter-actions" style="grid-column: 1 / -1; justify-content: flex-end; margin-top: .15rem;">
            @if($hasActiveFilters)
                <a href="{{ route('audit.index', [], false) }}" class="btn btn-ghost btn-sm" id="btn-clear-audit">
                    ✕ Limpiar filtros
                </a>
            @endif
            <button type="submit" class="btn btn-primary btn-sm" id="btn-filter-audit" style="padding:.52rem 1.1rem;">
                Aplicar filtros
            </button>
        </div>
    </div>
</form>

{{-- ── Contenido Principal de Auditoría ── --}}
<div class="card" style="overflow:hidden;">
    @if(count($preparedLogs) === 0)
        <div style="padding:3.25rem 1.5rem;text-align:center;color:var(--muted);">
            <svg width="42" height="42" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="margin:0 auto .85rem;display:block;opacity:.4;">
                <path stroke-linecap="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <div style="font-weight:800;color:var(--text-2);margin-bottom:.25rem;">No se encontraron movimientos</div>
            <div style="font-size:.86rem;">Prueba ajustando los filtros seleccionados.</div>
        </div>
    @else
        {{-- 1) VISTA ESCRITORIO: Tabla estructurada de 5 columnas claras --}}
        <div class="table-wrap audit-desktop-table">
            <table class="tbl">
                <thead>
                    <tr>
                        <th style="width:155px;">Cuándo</th>
                        <th style="width:210px;">Quién</th>
                        <th style="width:185px;">Qué acción</th>
                        <th style="width:165px;">Módulo / Registro</th>
                        <th>Detalle del movimiento</th>
                        <th style="width:110px;text-align:right;">Desglose</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($preparedLogs as $idx => $item)
                        <tr>
                            {{-- Cuándo --}}
                            <td style="white-space:nowrap;">
                                <div style="font-weight:800;font-size:.86rem;color:var(--text);"
                                     class="audit-local-date" data-utc="{{ $item['iso_utc'] }}">
                                    {{ $item['date_text'] }}
                                </div>
                                <div class="mono cell-muted audit-local-time" data-utc="{{ $item['iso_utc'] }}" style="font-size:.79rem;">
                                    {{ $item['time_text'] }}
                                </div>
                            </td>

                            {{-- Quién --}}
                            <td>
                                <div class="aud-who">
                                    <div class="aud-avatar {{ $item['is_admin'] ? 'aud-avatar--admin' : 'aud-avatar--user' }}">
                                        {{ $item['initial'] }}
                                    </div>
                                    <div style="min-width:0;">
                                        <div class="aud-username">{{ $item['username'] }}</div>
                                        <span class="aud-role-tag {{ $item['is_admin'] ? 'aud-role-tag--admin' : 'aud-role-tag--user' }}">
                                            {{ $item['role_label'] }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Qué acción --}}
                            <td>
                                <span class="aud-act {{ $item['act_cls'] }}">
                                    <span>{{ $item['act_icon'] }}</span>
                                    {{ $item['act_label'] }}
                                </span>
                            </td>

                            {{-- Sobre qué módulo / registro --}}
                            <td>
                                <div style="display:flex;flex-direction:column;align-items:flex-start;gap:.32rem;">
                                    <span class="aud-mod {{ $item['mod_cls'] }}">{{ $item['mod_label'] }}</span>
                                    @if($item['subject_label'])
                                        @if($item['subject_url'])
                                            <a href="{{ $item['subject_url'] }}" class="aud-subject-chip">
                                                {{ $item['subject_label'] }} →
                                            </a>
                                        @else
                                            <span class="aud-subject-chip">{{ $item['subject_label'] }}</span>
                                        @endif
                                    @endif
                                </div>
                            </td>

                            {{-- Descripción + Píldoras legibles --}}
                            <td>
                                <div style="font-weight:600;color:var(--text);font-size:.90rem;line-height:1.38;" class="break-words">
                                    {{ $item['description'] }}
                                </div>

                                @if(count($item['pills']) > 0)
                                    <div class="aud-meta-pills">
                                        @foreach(array_slice($item['pills'], 0, 4) as $pill)
                                            <span class="aud-meta-pill">
                                                {{ $pill['label'] }}: <strong>{{ $pill['value'] }}</strong>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif

                                @if(count($item['changes']) > 0)
                                    <div style="margin-top:.4rem;">
                                        <span class="badge badge-blue" style="font-size:.72rem;">
                                            ✎ {{ count($item['changes']) }} campo(s) comparado(s): anterior → nuevo
                                        </span>
                                    </div>
                                @endif
                            </td>

                            {{-- Botón Desglose --}}
                            <td style="text-align:right;white-space:nowrap;">
                                <button type="button" class="btn btn-ghost btn-sm"
                                        onclick="openAuditDetail({{ $idx }})">
                                    {{ count($item['changes']) > 0 ? 'Ver cambios' : 'Detalle' }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- 2) VISTA MÓVIL (Android & iPhone): Tarjetas apiladas limpias y escaneables con una mano --}}
        <div class="audit-mobile-list">
            @foreach($preparedLogs as $idx => $item)
                <div class="audit-mobile-card">
                    {{-- Fila superior: Quién + Cuándo --}}
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.6rem;">
                        <div class="aud-who">
                            <div class="aud-avatar {{ $item['is_admin'] ? 'aud-avatar--admin' : 'aud-avatar--user' }}">
                                {{ $item['initial'] }}
                            </div>
                            <div>
                                <div class="aud-username">{{ $item['username'] }}</div>
                                <span class="aud-role-tag {{ $item['is_admin'] ? 'aud-role-tag--admin' : 'aud-role-tag--user' }}">
                                    {{ $item['role_label'] }}
                                </span>
                            </div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <div style="font-weight:800;font-size:.80rem;color:var(--text);"
                                 class="audit-local-date" data-utc="{{ $item['iso_utc'] }}">
                                {{ $item['date_text'] }}
                            </div>
                            <div class="mono cell-muted audit-local-time" data-utc="{{ $item['iso_utc'] }}" style="font-size:.75rem;">
                                {{ $item['time_text'] }}
                            </div>
                        </div>
                    </div>

                    {{-- Etiquetas de Qué acción + Sobre qué módulo/registro --}}
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;">
                        <span class="aud-act {{ $item['act_cls'] }}">
                            <span>{{ $item['act_icon'] }}</span>
                            {{ $item['act_label'] }}
                        </span>
                        <span class="aud-mod {{ $item['mod_cls'] }}">{{ $item['mod_label'] }}</span>
                        @if($item['subject_label'])
                            @if($item['subject_url'])
                                <a href="{{ $item['subject_url'] }}" class="aud-subject-chip">{{ $item['subject_label'] }} →</a>
                            @else
                                <span class="aud-subject-chip">{{ $item['subject_label'] }}</span>
                            @endif
                        @endif
                    </div>

                    {{-- Descripción --}}
                    <div style="font-size:.90rem;font-weight:600;color:var(--text);line-height:1.4;" class="break-words">
                        {{ $item['description'] }}
                    </div>

                    {{-- Píldoras resumidas --}}
                    @if(count($item['pills']) > 0)
                        <div class="aud-meta-pills" style="margin-top:0;">
                            @foreach(array_slice($item['pills'], 0, 4) as $pill)
                                <span class="aud-meta-pill">{{ $pill['label'] }}: <strong>{{ $pill['value'] }}</strong></span>
                            @endforeach
                        </div>
                    @endif

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding-top:.2rem;">
                        <span style="font-size:.74rem;color:var(--muted);">{{ $item['device'] }}</span>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="openAuditDetail({{ $idx }})">
                            {{ count($item['changes']) > 0 ? 'Ver cambios (' . count($item['changes']) . ')' : 'Ver detalle' }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Paginación --}}
        @if($logs->hasPages())
            <div class="audit-pagination">
                <span>Mostrando <strong>{{ $logs->firstItem() }}–{{ $logs->lastItem() }}</strong> de <strong>{{ $logs->total() }}</strong> registros</span>
                <div class="audit-pagination-btns" style="display:flex;gap:.5rem;">
                    @if($logs->onFirstPage())
                        <span class="btn btn-ghost btn-sm" style="opacity:.42;pointer-events:none;">← Anterior</span>
                    @else
                        <a href="{{ $logs->previousPageUrl() }}" class="btn btn-ghost btn-sm" id="audit-prev-page">← Anterior</a>
                    @endif
                    @if($logs->hasMorePages())
                        <a href="{{ $logs->nextPageUrl() }}" class="btn btn-primary btn-sm" id="audit-next-page">Siguiente →</a>
                    @else
                        <span class="btn btn-ghost btn-sm" style="opacity:.42;pointer-events:none;">Siguiente →</span>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>

{{-- ── DRAWER DESPLEGABLE: DETALLE Y COMPARATIVA ANTES VS DESPUÉS ── --}}
<div class="drawer" id="auditDetailDrawer">
    <div class="drawer-head">
        <h3 class="drawer-title">
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            Detalle del movimiento
        </h3>
        <button type="button" class="drawer-close" onclick="closeDrawer('auditDetailDrawer')">✕</button>
    </div>
    <div class="drawer-body" id="auditDetailBody"></div>
    <div class="drawer-foot">
        <button type="button" class="btn btn-primary btn-full" onclick="closeDrawer('auditDetailDrawer')">Cerrar detalle</button>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function() {
    const AUDIT_ITEMS = @json($preparedLogs);

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function applyAuditLocalTimestamps() {
        document.querySelectorAll('.audit-local-date[data-utc]').forEach(function(el) {
            const d = new Date(el.getAttribute('data-utc'));
            if (!isNaN(d.getTime())) {
                el.textContent = d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
            }
        });
        document.querySelectorAll('.audit-local-time[data-utc]').forEach(function(el) {
            const d = new Date(el.getAttribute('data-utc'));
            if (!isNaN(d.getTime())) {
                el.textContent = d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
            }
        });
    }

    window.openAuditDetail = function(idx) {
        const item = AUDIT_ITEMS[idx];
        const body = document.getElementById('auditDetailBody');
        if (!item || !body) return;

        let localFull = item.full_dt;
        if (item.iso_utc) {
            const d = new Date(item.iso_utc);
            if (!isNaN(d.getTime())) {
                localFull = d.toLocaleDateString('es-MX', { day: '2-digit', month: 'long', year: 'numeric' })
                    + ' · ' + d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
            }
        }

        let subjectHtml = item.subject_label
            ? (item.subject_url
                ? `<a href="${esc(item.subject_url)}" class="aud-subject-chip" onclick="closeDrawer('auditDetailDrawer')">${esc(item.subject_label)} →</a>`
                : `<span class="aud-subject-chip">${esc(item.subject_label)}</span>`)
            : '<span class="cell-muted">General del sistema</span>';

        let changesSection = '';
        if (Array.isArray(item.changes) && item.changes.length > 0) {
            const cards = item.changes.map(ch => `
                <div class="aud-diff-card">
                    <div class="aud-diff-field">${esc(ch.field)}</div>
                    <div class="aud-diff-values">
                        <div>
                            <div style="font-size:.68rem;font-weight:700;color:#b91c1c;margin-bottom:2px;">VALOR ANTERIOR</div>
                            <div class="aud-val-old">${esc(ch.old)}</div>
                        </div>
                        <div class="aud-diff-arrow" style="color:var(--muted);font-weight:900;">→</div>
                        <div>
                            <div style="font-size:.68rem;font-weight:700;color:#047857;margin-bottom:2px;">VALOR NUEVO</div>
                            <div class="aud-val-new">${esc(ch.new)}</div>
                        </div>
                    </div>
                </div>
            `).join('');
            changesSection = `
                <div class="section-title" style="margin-top:1.15rem;">Modificaciones realizadas (${item.changes.length})</div>
                <div class="aud-diff-list">${cards}</div>
            `;
        }

        let pillsSection = '';
        if (Array.isArray(item.pills) && item.pills.length > 0) {
            const rows = item.pills.map(p => `
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.5rem 0;border-bottom:1px dashed rgba(26,111,207,.10);font-size:.88rem;">
                    <span style="color:var(--muted);font-weight:700;">${esc(p.label)}</span>
                    <span style="font-weight:800;color:var(--text);text-align:right;word-break:break-word;">${esc(p.value)}</span>
                </div>
            `).join('');
            pillsSection = `
                <div class="section-title" style="margin-top:1.15rem;">Datos registrados</div>
                <div style="background:#fafcff;border:1px solid var(--line);border-radius:10px;padding:.35rem .85rem;">${rows}</div>
            `;
        }

        body.innerHTML = `
            <div style="display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:.85rem;">
                <span class="aud-act ${esc(item.act_cls)}">${esc(item.act_icon)} ${esc(item.act_label)}</span>
                <span class="aud-mod ${esc(item.mod_cls)}">${esc(item.mod_label)}</span>
            </div>

            <div style="font-weight:800;font-size:1rem;color:var(--text);line-height:1.4;margin-bottom:1rem;">
                ${esc(item.description)}
            </div>

            <div style="background:#fafcff;border:1px solid var(--line);border-radius:12px;padding:.75rem .95rem;">
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.42rem 0;border-bottom:1px solid rgba(26,111,207,.08);font-size:.87rem;">
                    <span style="color:var(--muted);font-weight:700;">Realizado por</span>
                    <span style="font-weight:800;">${esc(item.username)} <span class="aud-role-tag ${item.is_admin ? 'aud-role-tag--admin' : 'aud-role-tag--user'}">${esc(item.role_label)}</span></span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.42rem 0;border-bottom:1px solid rgba(26,111,207,.08);font-size:.87rem;">
                    <span style="color:var(--muted);font-weight:700;">Registro afectado</span>
                    <span>${subjectHtml}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.42rem 0;border-bottom:1px solid rgba(26,111,207,.08);font-size:.87rem;">
                    <span style="color:var(--muted);font-weight:700;">Fecha y hora</span>
                    <span style="font-weight:700;">${esc(localFull)}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.42rem 0;border-bottom:1px solid rgba(26,111,207,.08);font-size:.87rem;">
                    <span style="color:var(--muted);font-weight:700;">Dispositivo</span>
                    <span style="font-weight:600;">${esc(item.device)}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:.75rem;padding:.42rem 0;font-size:.87rem;">
                    <span style="color:var(--muted);font-weight:700;">Dirección IP</span>
                    <span class="mono" style="font-weight:600;">${esc(item.ip)}</span>
                </div>
            </div>

            ${changesSection}
            ${pillsSection}
        `;

        openDrawer('auditDetailDrawer');
    };

    function applyAuditFilters(form) {
        if (!form) return;
        const basePath = form.getAttribute('action') || '/audit';
        const fd = new FormData(form);
        const params = new URLSearchParams();
        for (const [k, v] of fd.entries()) {
            if (typeof v === 'string' && v.trim() !== '') {
                params.append(k, v.trim());
            }
        }
        const qs = params.toString();
        const targetUrl = basePath + (qs ? '?' + qs : '');
        if (window.MyBankTurbo && typeof window.MyBankTurbo.visit === 'function') {
            window.MyBankTurbo.visit(targetUrl);
        } else {
            window.location.assign(targetUrl);
        }
    }

    const initAuditPage = function() {
        applyAuditLocalTimestamps();
        const filterForm = document.getElementById('auditFilterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                applyAuditFilters(filterForm);
            });
            filterForm.querySelectorAll('.audit-auto-filter').forEach(function(el) {
                el.addEventListener('change', function() {
                    applyAuditFilters(filterForm);
                });
            });
        }
    };

    if (typeof window.__mybOnReady === 'function') {
        window.__mybOnReady(initAuditPage);
    } else {
        document.addEventListener('DOMContentLoaded', initAuditPage);
    }
})();
</script>
@endpush
