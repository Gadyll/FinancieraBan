@extends('layouts.app')
@section('title', 'Clientes — MYBANK')

@push('styles')
<style>
/* ── Estilos específicos de la página Clientes ── */
.client-num  { font-weight: 800; font-family: 'Courier New', monospace; color: var(--blue); font-size: .88rem; white-space: nowrap; }
.client-name { font-weight: 700; white-space: nowrap; }
.client-sub  { font-size: .80rem; color: var(--muted); margin-top: .1rem; }

/* Secciones dentro de Drawers */
.form-section {
    font-size: .72rem; font-weight: 800; text-transform: uppercase;
    letter-spacing: .10em; color: var(--blue);
    padding: .5rem 0 .4rem;
    border-bottom: 2px solid rgba(26,111,207,.12);
    margin-bottom: .85rem; margin-top: 1rem;
    display: flex; align-items: center; gap: .5rem;
}
.form-section:first-child { margin-top: 0; }
.form-section svg { opacity: .7; }

/* ── Filtros en Encabezados de Columna ── */
.th-filterable {
    position: relative;
    cursor: pointer;
    user-select: none;
    transition: background-color .15s ease;
}
.th-filterable:hover {
    background-color: rgba(26, 111, 207, 0.05);
}
.th-filter-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .4rem;
}
.th-filter-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 6px;
    border: 1px solid rgba(26, 111, 207, 0.20);
    background: #ffffff;
    color: var(--blue);
    cursor: pointer;
    transition: all .15s ease;
    flex-shrink: 0;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.th-filterable:hover .th-filter-btn,
.th-filterable.has-filter .th-filter-btn {
    background: var(--blue);
    border-color: var(--blue);
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(26, 111, 207, 0.35);
}
.th-filter-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--blue);
    display: none;
    box-shadow: 0 0 0 2px #ffffff;
}
.th-filterable.has-filter .th-filter-dot {
    display: inline-block;
}

/* Recuadros / Popovers Flotantes de Búsqueda */
.col-filter-popover {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    min-width: 260px;
    background: #ffffff;
    border: 1.5px solid rgba(26, 111, 207, 0.22);
    border-radius: 12px;
    box-shadow: 0 12px 32px rgba(13, 27, 46, 0.18);
    z-index: 1050;
    padding: .85rem;
    display: none;
    text-transform: none;
    letter-spacing: normal;
    font-weight: normal;
    font-size: .88rem;
    animation: colPopoverAnim 0.18s cubic-bezier(0.16, 1, 0.3, 1) both;
}
.col-filter-popover.popover-right {
    left: auto;
    right: 0;
}
@keyframes colPopoverAnim {
    from { opacity: 0; transform: translateY(-4px) scale(0.97); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.col-filter-popover.show {
    display: block;
}
.popover-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: .6rem;
    padding-bottom: .4rem;
    border-bottom: 1px solid rgba(26, 111, 207, 0.10);
    font-size: .78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--blue);
}
.popover-close-btn {
    background: transparent;
    border: none;
    color: var(--muted);
    font-size: 1.25rem;
    line-height: 1;
    cursor: pointer;
    padding: 0 .2rem;
    border-radius: 4px;
}
.popover-close-btn:hover {
    color: var(--red);
}
.popover-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: .75rem;
    padding-top: .5rem;
    border-top: 1px solid rgba(26, 111, 207, 0.08);
}
.field-input-sm {
    padding: .45rem .75rem !important;
    font-size: .85rem !important;
    height: auto !important;
}

/* Grupo de botones para estado */
.status-pill-group {
    display: flex;
    flex-direction: column;
    gap: .35rem;
}
.status-pill-btn {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: .45rem .75rem;
    border-radius: 8px;
    border: 1px solid rgba(26, 111, 207, 0.12);
    background: #f8fafc;
    font-size: .82rem;
    font-weight: 600;
    color: var(--text-2);
    cursor: pointer;
    transition: all .15s ease;
    text-align: left;
    width: 100%;
}
.status-pill-btn:hover {
    background: rgba(26, 111, 207, 0.06);
    border-color: var(--blue);
    color: var(--blue);
}
.status-pill-btn.active {
    background: var(--blue);
    border-color: var(--blue);
    color: #ffffff;
}
.status-pill-btn.active .badge-dot {
    background-color: #ffffff !important;
}

/* Barra de filtros activos */
.active-filters-bar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .5rem;
    padding: .5rem .85rem;
    background: rgba(26, 111, 207, 0.05);
    border: 1px dashed rgba(26, 111, 207, 0.22);
    border-radius: 10px;
    margin-bottom: .85rem;
}
.active-filters-label {
    font-size: .76rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--blue);
    margin-right: .25rem;
}
.filter-chip {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    background: #ffffff;
    border: 1px solid rgba(26, 111, 207, 0.25);
    padding: .25rem .6rem;
    border-radius: 999px;
    font-size: .78rem;
    font-weight: 600;
    color: var(--text);
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.filter-chip-remove {
    background: none;
    border: none;
    color: var(--muted);
    font-size: .95rem;
    cursor: pointer;
    line-height: 1;
    display: flex;
    align-items: center;
}
.filter-chip-remove:hover {
    color: var(--red);
}
.btn-clear-all-chips {
    background: none;
    border: none;
    color: var(--red);
    font-size: .78rem;
    font-weight: 700;
    cursor: pointer;
    text-decoration: underline;
    margin-left: auto;
}

/* ── Adaptación móvil para filtros de columna y barra de búsqueda ── */
@media (max-width: 640px) {
    .col-filter-popover,
    .col-filter-popover.popover-right {
        position: fixed !important;
        left: 12px !important;
        right: 12px !important;
        top: auto !important;
        bottom: calc(14px + env(safe-area-inset-bottom, 0px)) !important;
        min-width: 0 !important;
        max-width: calc(100vw - 24px) !important;
        z-index: 10300 !important;
        padding: 1rem !important;
        border-radius: 16px !important;
        box-shadow: 0 20px 50px rgba(13, 27, 46, 0.34), 0 0 0 100vmax rgba(13, 27, 46, 0.28) !important;
    }
    .filter-toggle-btn {
        flex: 1;
        justify-content: center;
    }
}
</style>
@endpush

@section('content')
@php
    $maritalOptions = $maritalOptions ?? ['SOLTERO','CASADO','UNION LIBRE','VIUDO','DIVORCIADO'];
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <span class="breadcrumb-sep">›</span>
            Clientes
        </div>
        <h1 class="page-title">Clientes</h1>
        <p class="page-sub">Gestiona la información de tus clientes y asigna cobradores de manera eficiente.</p>
    </div>
    <div>
        <button class="btn btn-primary" onclick="openDrawer('registerClientDrawer')">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
            </svg>
            Registrar Cliente
        </button>
    </div>
</div>

@if(!empty($error))
    <div class="alert alert-danger" style="margin-bottom:1rem;">{{ $error }}</div>
@endif

<div class="row g-3">
    <div class="col-12">
        {{-- Advanced Filter and Search Bar --}}
        <div class="card mb-3" style="overflow:visible;">
            <div class="search-bar" style="border-bottom: none;">
                <div class="input-wrap" style="flex:1;min-width:220px;">
                    <span class="input-icon">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/>
                        </svg>
                    </span>
                    <input class="field-input" id="clientSearch" type="text" placeholder="Buscar por nombre o número..." oninput="filterClients()">
                </div>
                
                <button type="button" class="filter-toggle-btn" id="filterToggleBtn" onclick="toggleFilters()">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                    Filtros avanzados
                </button>
                <span id="clientsCountText" style="font-size:.84rem;color:var(--muted); font-weight: 600;">{{ count($clients) }} cliente(s)</span>
            </div>

            {{-- Collapsible filters --}}
            <div class="collapsible-filters" id="collapsibleFilters">
                <div class="grid-3">
                    <div class="field">
                        <label class="field-label">Estado Préstamo</label>
                        <select class="field-input field-select" id="filterLoanStatus" onchange="filterClients()">
                            <option value="">Todos</option>
                            <option value="AL_CORRIENTE">Al corriente</option>
                            <option value="ATRASADO">Atrasado</option>
                            <option value="SIN_PRESTAMO">Sin préstamo</option>
                        </select>
                    </div>
                    @php
                        $me = session('mybank_user');
                        $myId = $me['id'] ?? null;
                        $myRole = $me['role'] ?? 'USER';
                    @endphp
                    <div class="field">
                        <label class="field-label">Cobrador Asignado</label>
                        <select class="field-input field-select" id="filterCollector" onchange="filterClients()">
                            <option value="">Todos los clientes</option>
                            @if($myRole === 'USER' && $myId)
                                <option value="{{ $myId }}" style="font-weight: bold;">Mis clientes ({{ $me['username'] ?? 'Yo' }})</option>
                            @else
                                @foreach($collectors as $u)
                                    <option value="{{ $u['id'] }}">{{ $u['username'] }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="field-label">Estado Civil</label>
                        <select class="field-input field-select" id="filterMarital" onchange="filterClients()">
                            <option value="">Todos</option>
                            @foreach($maritalOptions as $op)
                                <option value="{{ $op }}">{{ $op }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        {{-- Table Card --}}
        <div class="card" style="overflow:visible;">
            {{-- Active Filter Chips Bar --}}
            <div class="active-filters-bar" id="activeFiltersBar" style="display:none; margin: 1rem 1.25rem .5rem;">
                <span class="active-filters-label">Filtros aplicados:</span>
                <div class="active-filters-chips" id="activeFiltersChips" style="display:flex;gap:.4rem;flex-wrap:wrap;"></div>
                <button type="button" class="btn-clear-all-chips" onclick="clearAllFilters()">
                    Limpiar todos los filtros
                </button>
            </div>

            <div class="card-body-flush">
                <div class="table-wrap" style="overflow-x:auto; overflow-y:visible; min-height: 380px;">
                    <table class="tbl" id="clientsTable">
                        <thead>
                            <tr>
                                {{-- N° Cliente --}}
                                <th class="th-filterable" id="th_number" onclick="openColPopover('number', event)">
                                    <div class="th-filter-header">
                                        <span>N° Cliente</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_number"></span>
                                            <button type="button" class="th-filter-btn" title="Buscar por N° de cliente">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover" id="popover_number" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Buscar N° Cliente</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="input-wrap">
                                            <span class="input-icon">
                                                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
                                            </span>
                                            <input type="text" class="field-input field-input-sm" id="col_filter_number" placeholder="Ej. Cliente00001..." oninput="filterClients()">
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('number')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                {{-- Nombre / Ocupación --}}
                                <th class="th-filterable" id="th_name" onclick="openColPopover('name', event)">
                                    <div class="th-filter-header">
                                        <span>Nombre / Ocupación</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_name"></span>
                                            <button type="button" class="th-filter-btn" title="Buscar por nombre u ocupación">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover" id="popover_name" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Buscar Nombre u Ocupación</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="input-wrap">
                                            <span class="input-icon">
                                                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
                                            </span>
                                            <input type="text" class="field-input field-input-sm" id="col_filter_name" placeholder="Ej. Cruz, Manuel, Comerciante..." oninput="filterClients()">
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('name')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                {{-- Teléfono --}}
                                <th class="th-filterable" id="th_phone" onclick="openColPopover('phone', event)">
                                    <div class="th-filter-header">
                                        <span>Teléfono</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_phone"></span>
                                            <button type="button" class="th-filter-btn" title="Buscar por teléfono">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover" id="popover_phone" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Buscar por Teléfono</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="input-wrap">
                                            <span class="input-icon">
                                                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                            </span>
                                            <input type="text" class="field-input field-input-sm digits-only" id="col_filter_phone" placeholder="Ej. 71229..." oninput="filterClients()">
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('phone')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                {{-- Cobrador Asignado --}}
                                <th class="th-filterable" id="th_collector" onclick="openColPopover('collector', event)">
                                    <div class="th-filter-header">
                                        <span>Cobrador Asignado</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_collector"></span>
                                            <button type="button" class="th-filter-btn" title="Filtrar por cobrador">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover" id="popover_collector" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Filtrar por Cobrador</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="field" style="margin-bottom:0;">
                                            <select class="field-input field-select field-input-sm" id="col_filter_collector" onchange="syncCollectorFilter(this.value)">
                                                <option value="">Todos los cobradores</option>
                                                @if($myRole === 'USER' && $myId)
                                                    <option value="{{ $myId }}" style="font-weight: bold;">⭐ Mis clientes ({{ $me['username'] ?? 'Yo' }})</option>
                                                @else
                                                    <option value="UNASSIGNED">⚪ Sin asignar</option>
                                                    @foreach($collectors as $u)
                                                        <option value="{{ $u['id'] }}">{{ $u['username'] }}</option>
                                                    @endforeach
                                                @endif
                                            </select>
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('collector')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                {{-- Estado préstamo --}}
                                <th class="th-filterable" id="th_loan_status" onclick="openColPopover('loan_status', event)">
                                    <div class="th-filter-header">
                                        <span>Estado préstamo</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_loan_status"></span>
                                            <button type="button" class="th-filter-btn" title="Filtrar por estado del préstamo">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 6v6l4 2"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover popover-right" id="popover_loan_status" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Estado del Préstamo</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="status-pill-group">
                                            <button type="button" class="status-pill-btn active" data-status="" onclick="setColLoanStatus('')">
                                                <span>📋</span> Todos los estados
                                            </button>
                                            <button type="button" class="status-pill-btn" data-status="AL_CORRIENTE" onclick="setColLoanStatus('AL_CORRIENTE')">
                                                <span class="badge-dot" style="background:#0db88a;"></span> Al corriente
                                            </button>
                                            <button type="button" class="status-pill-btn" data-status="ATRASADO" onclick="setColLoanStatus('ATRASADO')">
                                                <span class="badge-dot" style="background:#e03a3a;"></span> Atrasado
                                            </button>
                                            <button type="button" class="status-pill-btn" data-status="SIN_PRESTAMO" onclick="setColLoanStatus('SIN_PRESTAMO')">
                                                <span class="badge-dot" style="background:#8896a8;"></span> Sin préstamo
                                            </button>
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('loan_status')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                {{-- Próximo pago --}}
                                <th class="th-filterable" id="th_next_due" onclick="openColPopover('next_due', event)">
                                    <div class="th-filter-header">
                                        <span>Próximo pago</span>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <span class="th-filter-dot" id="dot_next_due"></span>
                                            <button type="button" class="th-filter-btn" title="Buscar por fecha de próximo pago">
                                                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-filter-popover popover-right" id="popover_next_due" onclick="event.stopPropagation()">
                                        <div class="popover-head">
                                            <span>Buscar Próximo Pago</span>
                                            <button type="button" class="popover-close-btn" onclick="closeAllPopovers()">&times;</button>
                                        </div>
                                        <div class="field" style="margin-bottom:.5rem;">
                                            <label class="field-label" style="font-size:.74rem;">Por fecha exacta:</label>
                                            <input type="date" class="field-input field-input-sm" id="col_filter_next_due" onchange="filterClients()">
                                        </div>
                                        <div class="field" style="margin-bottom:0;">
                                            <label class="field-label" style="font-size:.74rem;">O texto (ej. 2026-07 o 13):</label>
                                            <input type="text" class="field-input field-input-sm" id="col_filter_next_due_text" placeholder="Año, mes o día..." oninput="filterClients()">
                                        </div>
                                        <div class="popover-foot">
                                            <button type="button" class="btn btn-ghost btn-sm" onclick="clearColFilter('next_due')">Limpiar</button>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="closeAllPopovers()">Aceptar</button>
                                        </div>
                                    </div>
                                </th>

                                <th style="width: 230px; text-align: right;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- Fila cuando no hay resultados de búsqueda --}}
                            <tr id="noResultsRow" style="display:none;">
                                <td colspan="7" style="text-align: center; padding: 3rem 1.5rem;">
                                    <div style="max-width: 360px; margin: 0 auto; color: var(--muted);">
                                        <svg width="40" height="40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="margin: 0 auto .75rem; opacity: .45; display:block;">
                                            <circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/>
                                        </svg>
                                        <div style="font-weight: 700; color: var(--text); font-size: 1rem; margin-bottom: .35rem;">No se encontraron clientes</div>
                                        <p style="font-size: .85rem; margin-bottom: 1rem;">Ningún cliente coincide con los criterios de búsqueda o filtros seleccionados.</p>
                                        <button type="button" class="btn btn-ghost btn-sm" onclick="clearAllFilters()">
                                            Restablecer todos los filtros
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @forelse($clients as $c)
                                @php
                                    $cid     = $c['id'] ?? null;
                                    $assigned= $c['assigned_username'] ?? null;
                                    $loanSt  = $c['loan_status'] ?? null;
                                    $overdue = (int)($c['overdue_count'] ?? 0);
                                    $nextDue = $c['next_due_date'] ?? null;

                                    if($loanSt === 'AL_CORRIENTE'){
                                        $rowCls = 'row-paid'; $bCls = 'badge-teal'; $bLbl = 'Al corriente';
                                        $loanDataSt = 'AL_CORRIENTE';
                                    } elseif($loanSt === 'ATRASADO'){
                                        $rowCls = 'row-late'; $bCls = 'badge-red'; $bLbl = 'Atrasado ('.$overdue.')';
                                        $loanDataSt = 'ATRASADO';
                                    } else {
                                        $rowCls = ''; $bCls = 'badge-gray'; $bLbl = 'Sin préstamo';
                                        $loanDataSt = 'SIN_PRESTAMO';
                                    }
                                @endphp
                                <tr class="{{ $rowCls }}"
                                    data-number="{{ strtolower($c['client_number'] ?? '') }}"
                                    data-name="{{ strtolower(($c['full_name']??'').' '.($c['occupation']??'')) }}"
                                    data-phone="{{ preg_replace('/\D/', '', $c['phone'] ?? '') }}"
                                    data-collector-id="{{ $c['assigned_user_id'] ?? '' }}"
                                    data-collector-name="{{ strtolower($c['assigned_username'] ?? '') }}"
                                    data-loan-status="{{ $loanDataSt }}"
                                    data-next-due="{{ $nextDue ?? '' }}"
                                    data-marital-status="{{ $c['marital_status'] ?? '' }}">
                                    <td>
                                        <span class="client-num">{{ $c['client_number'] ?? '—' }}</span>
                                    </td>
                                    <td>
                                        <a href="{{ route('clients.show', ['clientId'=>$cid]) }}" style="text-decoration:none;">
                                            <div class="client-name" style="color:var(--blue);">{{ $c['full_name'] ?? '—' }}</div>
                                        </a>
                                        @if(!empty($c['occupation']))
                                            <div class="client-sub">{{ $c['occupation'] }} • ${{ number_format($c['monthly_income'] ?? 0, 2) }}</div>
                                        @endif
                                    </td>
                                    <td class="mono cell-muted">{{ $c['phone'] ?? '—' }}</td>
                                    <td>
                                        @if($cid)
                                            @if($myRole === 'ADMIN')
                                                <form method="POST" action="{{ route('clients.assign', ['clientId'=>$cid], false) }}" style="margin:0;">
                                                    @csrf
                                                    <div class="assign-inline">
                                                        <select name="user_id" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()" required>
                                                            <option value="">— Sin asignar —</option>
                                                            @foreach($collectors as $u)
                                                                <option value="{{ $u['id'] }}" @selected(($c['assigned_user_id']??null)==$u['id'])>
                                                                    {{ $u['username'] }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </form>
                                            @else
                                                <span class="cell-muted">{{ $c['assigned_username'] ?? '— Sin asignar —' }}</span>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $bCls }}">
                                            <span class="badge-dot"></span>
                                            {{ $bLbl }}
                                        </span>
                                    </td>
                                    <td class="mono cell-muted" style="font-size:.82rem;">
                                        {{ $nextDue ?? '—' }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        @if($cid)
                                            <div style="display:inline-flex; align-items:center; gap:.35rem; justify-content:flex-end;">
                                                <a href="{{ route('clients.show', ['clientId'=>$cid]) }}" class="btn btn-ghost btn-sm" title="Ver perfil y aval">
                                                    Perfil
                                                </a>
                                                <a href="{{ route('loans.create', ['client_id'=>$cid]) }}" class="btn btn-primary btn-sm" title="Asignar préstamo">
                                                    + Préstamo
                                                </a>
                                                <button type="button" class="btn btn-ghost btn-sm" onclick='openEdit({{ $cid }}, @json($c))' title="Editar cliente y aval">
                                                    Editar
                                                </button>
                                                <div class="meatball-menu">
                                                    <button class="meatball-btn" type="button" aria-label="Más acciones">
                                                        <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24">
                                                            <path d="M12 8c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm0 2c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z"/>
                                                        </svg>
                                                    </button>
                                                    <div class="meatball-dropdown">
                                                        <a href="{{ route('clients.show', ['clientId'=>$cid]) }}" class="meatball-item">
                                                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                                            </svg>
                                                            Ver Perfil y Aval
                                                        </a>
                                                        <a href="{{ route('loans.create', ['client_id'=>$cid]) }}" class="meatball-item">
                                                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
                                                            </svg>
                                                            Asignar Préstamo
                                                        </a>
                                                        <button type="button" class="meatball-item" onclick='openEdit({{ $cid }}, @json($c))'>
                                                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                            </svg>
                                                            Editar Cliente / Aval
                                                        </button>
                                                        @if($myRole === 'ADMIN')
                                                            @if($loanSt !== null && $loanSt !== 'SIN_PRESTAMO')
                                                                <button type="button" class="meatball-item text-danger" onclick="showToast('No se puede eliminar un cliente con préstamos registrados.', 'danger')">
                                                                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <polyline points="3 6 5 6 21 6"/><path stroke-linecap="round" d="M19 6l-1 14H6L5 6M10 11v6M14 11v6M9 6V4h6v2"/>
                                                                    </svg>
                                                                    Borrar Cliente
                                                                </button>
                                                            @else
                                                                <form method="POST" action="{{ route('clients.destroy', ['clientId' => $cid], false) }}" style="margin:0;">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="meatball-item text-danger btn-confirm" data-confirm-text="¿Confirmar borrar?">
                                                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                            <polyline points="3 6 5 6 21 6"/><path stroke-linecap="round" d="M19 6l-1 14H6L5 6M10 11v6M14 11v6M9 6V4h6v2"/>
                                                                        </svg>
                                                                        Borrar Cliente
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="text-align:center;padding:3rem;color:var(--muted);">
                                        <svg width="36" height="36" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="display:block;margin:0 auto .75rem;opacity:.35;">
                                            <path stroke-linecap="round" d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z"/>
                                        </svg>
                                        No hay clientes registrados aún.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $formCtx       = old('_form_context');
    $isCreateError = $errors->any() && ($formCtx === 'create_client' || $errors->has('client_create'));
    $isEditError   = $errors->any() && ($formCtx === 'edit_client'   || $errors->has('client_update'));
    $maxAdultBirth = date('Y-m-d', strtotime('-18 years'));
@endphp

{{-- ── DRAWER: REGISTRAR CLIENTE ── --}}
<div class="drawer" id="registerClientDrawer">
    <div class="drawer-head">
        <h3 class="drawer-title">
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
            </svg>
            Registrar nuevo cliente
        </h3>
        <button type="button" class="drawer-close" onclick="closeDrawer('registerClientDrawer')">✕</button>
    </div>
    <form method="POST" action="{{ route('clients.store', [], false) }}" id="registerClientForm" autocomplete="off" novalidate>
        @csrf
        <input type="hidden" name="_form_context" value="create_client">
        <div class="drawer-body" id="registerDrawerBody">

            {{-- Resumen superior de validación sin cerrar el formulario --}}
            <div id="registerValidationBanner" class="drawer-validation-banner" role="alert" style="{{ $isCreateError ? 'display:block;' : 'display:none;' }}">
                <div style="font-weight:800;display:flex;align-items:center;gap:.45rem;">
                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#e03a3a" stroke-width="2.4" style="flex-shrink:0;">
                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span>Corrige los campos marcados en rojo para continuar:</span>
                </div>
                <ul id="registerValidationList">
                    @if($isCreateError)
                        @foreach($errors->all() as $errMsg)
                            <li>{{ $errMsg }}</li>
                        @endforeach
                    @endif
                </ul>
            </div>

            <div class="form-section">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                </svg>
                Datos personales
            </div>

            <div class="field">
                <label class="field-label field-required">Nombre completo</label>
                <input class="field-input {{ $isCreateError && $errors->has('full_name') ? 'is-invalid' : '' }}"
                       name="full_name" value="{{ $isCreateError ? old('full_name') : '' }}" maxlength="150" required>
                <div class="field-error-msg" data-error-for="full_name" style="{{ ($isCreateError && $errors->has('full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('full_name') : '' }}</div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="field-label field-required">Teléfono</label>
                    <input class="field-input digits-only {{ $isCreateError && $errors->has('phone') ? 'is-invalid' : '' }}"
                           name="phone" value="{{ $isCreateError ? old('phone') : '' }}"
                           maxlength="10" inputmode="numeric" required>
                    <div class="field-hint">10 dígitos numéricos</div>
                    <div class="field-error-msg" data-error-for="phone" style="{{ ($isCreateError && $errors->has('phone')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('phone') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label field-required">Estado civil</label>
                    <select class="field-input field-select {{ $isCreateError && $errors->has('marital_status') ? 'is-invalid' : '' }}"
                            name="marital_status" required>
                        <option value="">— Seleccionar —</option>
                        @foreach($maritalOptions as $op)
                            <option value="{{ $op }}" @selected($isCreateError && old('marital_status') === $op)>{{ $op }}</option>
                        @endforeach
                    </select>
                    <div class="field-error-msg" data-error-for="marital_status" style="{{ ($isCreateError && $errors->has('marital_status')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('marital_status') : '' }}</div>
                </div>
            </div>

            <div class="field">
                <label class="field-label field-required">Dirección</label>
                <input class="field-input {{ $isCreateError && $errors->has('address') ? 'is-invalid' : '' }}"
                       name="address" value="{{ $isCreateError ? old('address') : '' }}" maxlength="255" required>
                <div class="field-error-msg" data-error-for="address" style="{{ ($isCreateError && $errors->has('address')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('address') : '' }}</div>
            </div>

            <div class="field">
                <label class="field-label">Nombre del cónyuge</label>
                <input class="field-input {{ $isCreateError && $errors->has('spouse_full_name') ? 'is-invalid' : '' }}"
                       name="spouse_full_name" value="{{ $isCreateError ? old('spouse_full_name') : '' }}" maxlength="150">
                <div class="field-error-msg" data-error-for="spouse_full_name" style="{{ ($isCreateError && $errors->has('spouse_full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('spouse_full_name') : '' }}</div>
            </div>

            <div class="grid-3">
                <div class="field">
                    <label class="field-label">Fecha nacimiento</label>
                    <input class="field-input {{ $isCreateError && $errors->has('birth_date') ? 'is-invalid' : '' }}"
                           type="date" name="birth_date" value="{{ $isCreateError ? old('birth_date') : '' }}" max="{{ $maxAdultBirth }}">
                    <div class="field-error-msg" data-error-for="birth_date" style="{{ ($isCreateError && $errors->has('birth_date')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('birth_date') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label">Ocupación</label>
                    <input class="field-input {{ $isCreateError && $errors->has('occupation') ? 'is-invalid' : '' }}"
                           name="occupation" value="{{ $isCreateError ? old('occupation') : '' }}" maxlength="100">
                    <div class="field-error-msg" data-error-for="occupation" style="{{ ($isCreateError && $errors->has('occupation')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('occupation') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label">Ingreso mensual</label>
                    <input class="field-input {{ $isCreateError && $errors->has('monthly_income') ? 'is-invalid' : '' }}"
                           type="number" name="monthly_income" value="{{ $isCreateError ? old('monthly_income') : '' }}" min="0" step="100">
                    <div class="field-error-msg" data-error-for="monthly_income" style="{{ ($isCreateError && $errors->has('monthly_income')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('monthly_income') : '' }}</div>
                </div>
            </div>

            <div class="form-section">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Datos del AVAL (obligatorio)
            </div>

            <div class="field">
                <label class="field-label field-required">Nombre completo del aval</label>
                <input class="field-input {{ $isCreateError && $errors->has('guarantor_full_name') ? 'is-invalid' : '' }}"
                       name="guarantor_full_name" value="{{ $isCreateError ? old('guarantor_full_name') : '' }}" maxlength="150" required>
                <div class="field-error-msg" data-error-for="guarantor_full_name" style="{{ ($isCreateError && $errors->has('guarantor_full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('guarantor_full_name') : '' }}</div>
            </div>

            <div class="field">
                <label class="field-label field-required">Dirección del aval</label>
                <input class="field-input {{ $isCreateError && $errors->has('guarantor_address') ? 'is-invalid' : '' }}"
                       name="guarantor_address" value="{{ $isCreateError ? old('guarantor_address') : '' }}" maxlength="255" required>
                <div class="field-error-msg" data-error-for="guarantor_address" style="{{ ($isCreateError && $errors->has('guarantor_address')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('guarantor_address') : '' }}</div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="field-label field-required">Teléfono del aval</label>
                    <input class="field-input digits-only {{ $isCreateError && $errors->has('guarantor_phone') ? 'is-invalid' : '' }}"
                           name="guarantor_phone" value="{{ $isCreateError ? old('guarantor_phone') : '' }}"
                           maxlength="10" inputmode="numeric" required>
                    <div class="field-hint">10 dígitos numéricos</div>
                    <div class="field-error-msg" data-error-for="guarantor_phone" style="{{ ($isCreateError && $errors->has('guarantor_phone')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('guarantor_phone') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label field-required">Estado civil del aval</label>
                    <select class="field-input field-select {{ $isCreateError && $errors->has('guarantor_marital_status') ? 'is-invalid' : '' }}"
                            name="guarantor_marital_status" required>
                        <option value="">— Seleccionar —</option>
                        @foreach($maritalOptions as $op)
                            <option value="{{ $op }}" @selected($isCreateError && old('guarantor_marital_status') === $op)>{{ $op }}</option>
                        @endforeach
                    </select>
                    <div class="field-error-msg" data-error-for="guarantor_marital_status" style="{{ ($isCreateError && $errors->has('guarantor_marital_status')) ? 'display:flex;' : 'display:none;' }}">{{ $isCreateError ? $errors->first('guarantor_marital_status') : '' }}</div>
                </div>
            </div>
        </div>
        <div class="drawer-foot">
            <button type="button" class="btn btn-ghost" onclick="closeDrawer('registerClientDrawer')">Cancelar</button>
            <button type="submit" class="btn btn-primary">Registrar cliente</button>
        </div>
    </form>
</div>

{{-- ── DRAWER: EDITAR CLIENTE ── --}}
<div class="drawer" id="editClientDrawer">
    <div class="drawer-head">
        <h3 class="drawer-title">✏️ Editar cliente</h3>
        <button type="button" class="drawer-close" onclick="closeDrawer('editClientDrawer')">✕</button>
    </div>
    <form method="POST" id="editForm" action="{{ $isEditError && old('_edit_client_id') ? url('/clients/' . old('_edit_client_id')) : '' }}" autocomplete="off" novalidate>
        @csrf @method('PATCH')
        <input type="hidden" name="_form_context" value="edit_client">
        <input type="hidden" name="_edit_client_id" id="e_client_id" value="{{ $isEditError ? old('_edit_client_id') : '' }}">
        <div class="drawer-body" id="editDrawerBody">

            <div id="editValidationBanner" class="drawer-validation-banner" role="alert" style="{{ $isEditError ? 'display:block;' : 'display:none;' }}">
                <div style="font-weight:800;display:flex;align-items:center;gap:.45rem;">
                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#e03a3a" stroke-width="2.4" style="flex-shrink:0;">
                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span>Corrige los campos marcados en rojo para guardar:</span>
                </div>
                <ul id="editValidationList">
                    @if($isEditError)
                        @foreach($errors->all() as $errMsg)
                            <li>{{ $errMsg }}</li>
                        @endforeach
                    @endif
                </ul>
            </div>

            <div class="form-section">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                </svg>
                Datos personales
            </div>

            <div class="field">
                <label class="field-label field-required">Nombre completo</label>
                <input class="field-input {{ $isEditError && $errors->has('full_name') ? 'is-invalid' : '' }}"
                       id="e_full_name" name="full_name" value="{{ $isEditError ? old('full_name') : '' }}" maxlength="150" required>
                <div class="field-error-msg" data-error-for="full_name" style="{{ ($isEditError && $errors->has('full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('full_name') : '' }}</div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="field-label field-required">Teléfono</label>
                    <input class="field-input digits-only {{ $isEditError && $errors->has('phone') ? 'is-invalid' : '' }}"
                           id="e_phone" name="phone" value="{{ $isEditError ? old('phone') : '' }}" maxlength="10" inputmode="numeric" required>
                    <div class="field-error-msg" data-error-for="phone" style="{{ ($isEditError && $errors->has('phone')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('phone') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label field-required">Estado civil</label>
                    <select class="field-input field-select {{ $isEditError && $errors->has('marital_status') ? 'is-invalid' : '' }}"
                            id="e_marital" name="marital_status" required>
                        <option value="">— Seleccionar —</option>
                        @foreach($maritalOptions as $opt)
                            <option value="{{ $opt }}" @selected($isEditError && old('marital_status') === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                    <div class="field-error-msg" data-error-for="marital_status" style="{{ ($isEditError && $errors->has('marital_status')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('marital_status') : '' }}</div>
                </div>
            </div>

            <div class="field">
                <label class="field-label field-required">Dirección</label>
                <input class="field-input {{ $isEditError && $errors->has('address') ? 'is-invalid' : '' }}"
                       id="e_address" name="address" value="{{ $isEditError ? old('address') : '' }}" maxlength="255" required>
                <div class="field-error-msg" data-error-for="address" style="{{ ($isEditError && $errors->has('address')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('address') : '' }}</div>
            </div>

            <div class="grid-3">
                <div class="field">
                    <label class="field-label">Cónyuge</label>
                    <input class="field-input {{ $isEditError && $errors->has('spouse_full_name') ? 'is-invalid' : '' }}"
                           id="e_spouse" name="spouse_full_name" value="{{ $isEditError ? old('spouse_full_name') : '' }}" maxlength="150">
                    <div class="field-error-msg" data-error-for="spouse_full_name" style="{{ ($isEditError && $errors->has('spouse_full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('spouse_full_name') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label">Ocupación</label>
                    <input class="field-input {{ $isEditError && $errors->has('occupation') ? 'is-invalid' : '' }}"
                           id="e_occupation" name="occupation" value="{{ $isEditError ? old('occupation') : '' }}" maxlength="100">
                    <div class="field-error-msg" data-error-for="occupation" style="{{ ($isEditError && $errors->has('occupation')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('occupation') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label">Fecha nacimiento</label>
                    <input class="field-input {{ $isEditError && $errors->has('birth_date') ? 'is-invalid' : '' }}"
                           type="date" id="e_birth" name="birth_date" value="{{ $isEditError ? old('birth_date') : '' }}" max="{{ $maxAdultBirth }}">
                    <div class="field-error-msg" data-error-for="birth_date" style="{{ ($isEditError && $errors->has('birth_date')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('birth_date') : '' }}</div>
                </div>
            </div>

            <div class="field">
                <label class="field-label">Ingreso mensual</label>
                <input class="field-input {{ $isEditError && $errors->has('monthly_income') ? 'is-invalid' : '' }}"
                       type="number" step="0.01" id="e_income" name="monthly_income" value="{{ $isEditError ? old('monthly_income') : '' }}" min="0">
                <div class="field-error-msg" data-error-for="monthly_income" style="{{ ($isEditError && $errors->has('monthly_income')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('monthly_income') : '' }}</div>
            </div>

            <div class="form-section">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Datos del AVAL
            </div>

            <div class="field">
                <label class="field-label field-required">Nombre completo del aval</label>
                <input class="field-input {{ $isEditError && $errors->has('guarantor_full_name') ? 'is-invalid' : '' }}"
                       id="e_gname" name="guarantor_full_name" value="{{ $isEditError ? old('guarantor_full_name') : '' }}" maxlength="150" required>
                <div class="field-error-msg" data-error-for="guarantor_full_name" style="{{ ($isEditError && $errors->has('guarantor_full_name')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('guarantor_full_name') : '' }}</div>
            </div>

            <div class="field">
                <label class="field-label field-required">Dirección del aval</label>
                <input class="field-input {{ $isEditError && $errors->has('guarantor_address') ? 'is-invalid' : '' }}"
                       id="e_gaddress" name="guarantor_address" value="{{ $isEditError ? old('guarantor_address') : '' }}" maxlength="255" required>
                <div class="field-error-msg" data-error-for="guarantor_address" style="{{ ($isEditError && $errors->has('guarantor_address')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('guarantor_address') : '' }}</div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="field-label field-required">Teléfono del aval</label>
                    <input class="field-input digits-only {{ $isEditError && $errors->has('guarantor_phone') ? 'is-invalid' : '' }}"
                           id="e_gphone" name="guarantor_phone" value="{{ $isEditError ? old('guarantor_phone') : '' }}" maxlength="10" inputmode="numeric" required>
                    <div class="field-error-msg" data-error-for="guarantor_phone" style="{{ ($isEditError && $errors->has('guarantor_phone')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('guarantor_phone') : '' }}</div>
                </div>
                <div class="field">
                    <label class="field-label field-required">Estado civil del aval</label>
                    <select class="field-input field-select {{ $isEditError && $errors->has('guarantor_marital_status') ? 'is-invalid' : '' }}"
                            id="e_gmarital" name="guarantor_marital_status" required>
                        <option value="">— Seleccionar —</option>
                        @foreach($maritalOptions as $opt)
                            <option value="{{ $opt }}" @selected($isEditError && old('guarantor_marital_status') === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                    <div class="field-error-msg" data-error-for="guarantor_marital_status" style="{{ ($isEditError && $errors->has('guarantor_marital_status')) ? 'display:flex;' : 'display:none;' }}">{{ $isEditError ? $errors->first('guarantor_marital_status') : '' }}</div>
                </div>
            </div>
        </div>
        <div class="drawer-foot">
            <button type="button" class="btn btn-ghost" onclick="closeDrawer('editClientDrawer')">Cancelar</button>
            <button type="submit" class="btn btn-primary">💾 Guardar cambios</button>
        </div>
    </form>
</div>

@endsection

@push('scripts')
<script>
// ── Validación Persistente de Formularios de Cliente (Sin Cerrar ni Borrar Datos Válidos) ──
const VALID_MARITAL_OPTIONS = @json($maritalOptions);
const MAX_ADULT_BIRTH_DATE  = @json($maxAdultBirth);

function clearFormValidationState(form, bannerId, listId) {
    if (!form) return;
    form.querySelectorAll('.field-input.is-invalid').forEach(function(el) {
        el.classList.remove('is-invalid', 'shake-error');
    });
    form.querySelectorAll('.field-error-msg').forEach(function(msgEl) {
        msgEl.textContent = '';
        msgEl.style.display = 'none';
    });
    const banner = document.getElementById(bannerId);
    const list   = document.getElementById(listId);
    if (banner) banner.style.display = 'none';
    if (list)   list.innerHTML = '';
}

function validateSingleClientField(input) {
    if (!input || !input.name) return '';
    const name = input.name;
    const val  = (input.value || '').trim();

    switch (name) {
        case 'full_name':
            if (!val) return 'El nombre completo del cliente es obligatorio.';
            if (val.length < 3) return 'El nombre completo del cliente debe tener al menos 3 caracteres.';
            if (val.length > 150) return 'El nombre completo no puede exceder 150 caracteres.';
            return '';
        case 'phone':
            if (!val) return 'El teléfono del cliente es obligatorio.';
            if (!/^\d{10}$/.test(val)) return 'El teléfono del cliente debe tener exactamente 10 dígitos numéricos (faltan ' + Math.max(0, 10 - val.replace(/\D/g, '').length) + ').';
            return '';
        case 'marital_status':
            if (!val || !VALID_MARITAL_OPTIONS.includes(val)) return 'Debes seleccionar el estado civil del cliente.';
            return '';
        case 'address':
            if (!val) return 'La dirección del cliente es obligatoria.';
            if (val.length < 3) return 'La dirección del cliente debe tener al menos 3 caracteres.';
            if (val.length > 255) return 'La dirección no puede exceder 255 caracteres.';
            return '';
        case 'spouse_full_name':
            if (val && val.length > 150) return 'El nombre del cónyuge no puede exceder 150 caracteres.';
            return '';
        case 'birth_date':
            if (val) {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(val) || isNaN(Date.parse(val + 'T00:00:00'))) {
                    return 'La fecha de nacimiento no tiene un formato válido.';
                }
                if (val > MAX_ADULT_BIRTH_DATE) {
                    return 'El cliente debe ser mayor de 18 años.';
                }
            }
            return '';
        case 'occupation':
            if (val && val.length > 100) return 'La ocupación no puede exceder 100 caracteres.';
            return '';
        case 'monthly_income':
            if (val !== '') {
                const num = Number(val);
                if (Number.isNaN(num) || num < 0) return 'El ingreso mensual debe ser un número mayor o igual a 0.';
            }
            return '';
        case 'guarantor_full_name':
            if (!val) return 'El nombre completo del aval es obligatorio.';
            if (val.length < 3) return 'El nombre completo del aval debe tener al menos 3 caracteres.';
            if (val.length > 150) return 'El nombre del aval no puede exceder 150 caracteres.';
            return '';
        case 'guarantor_address':
            if (!val) return 'La dirección del aval es obligatoria.';
            if (val.length < 3) return 'La dirección del aval debe tener al menos 3 caracteres.';
            if (val.length > 255) return 'La dirección del aval no puede exceder 255 caracteres.';
            return '';
        case 'guarantor_phone':
            if (!val) return 'El teléfono del aval es obligatorio.';
            if (!/^\d{10}$/.test(val)) return 'El teléfono del aval debe tener exactamente 10 dígitos numéricos (faltan ' + Math.max(0, 10 - val.replace(/\D/g, '').length) + ').';
            return '';
        case 'guarantor_marital_status':
            if (!val || !VALID_MARITAL_OPTIONS.includes(val)) return 'Debes seleccionar el estado civil del aval.';
            return '';
        default:
            return '';
    }
}

function setFieldInvalidState(form, input, errorMsg) {
    const errBox = form.querySelector('.field-error-msg[data-error-for="' + input.name + '"]');
    if (errorMsg) {
        input.classList.remove('shake-error');
        void input.offsetWidth; // reinicia animación sutil
        input.classList.add('is-invalid', 'shake-error');
        input.setAttribute('aria-invalid', 'true');
        if (errBox) {
            errBox.textContent = errorMsg;
            errBox.style.display = 'flex';
        }
    } else {
        input.classList.remove('is-invalid', 'shake-error');
        input.removeAttribute('aria-invalid');
        if (errBox) {
            errBox.textContent = '';
            errBox.style.display = 'none';
        }
    }
}

function attachClientFormValidation(formId, bannerId, listId, bodyId) {
    const form   = document.getElementById(formId);
    const banner = document.getElementById(bannerId);
    const list   = document.getElementById(listId);
    const body   = document.getElementById(bodyId);
    if (!form) return;

    const trackedNames = [
        'full_name', 'phone', 'marital_status', 'address',
        'spouse_full_name', 'birth_date', 'occupation', 'monthly_income',
        'guarantor_full_name', 'guarantor_address', 'guarantor_phone', 'guarantor_marital_status'
    ];

    function refreshSummaryBanner() {
        if (!banner || !list) return;
        const activeMessages = [];
        trackedNames.forEach(function(fName) {
            const errBox = form.querySelector('.field-error-msg[data-error-for="' + fName + '"]');
            if (errBox && errBox.style.display !== 'none' && errBox.textContent.trim() !== '') {
                activeMessages.push(errBox.textContent.trim());
            }
        });
        if (activeMessages.length > 0) {
            list.innerHTML = '';
            activeMessages.forEach(function(m) {
                const li = document.createElement('li');
                li.textContent = m;
                list.appendChild(li);
            });
            banner.style.display = 'block';
        } else {
            list.innerHTML = '';
            banner.style.display = 'none';
        }
    }

    // Limpieza en vivo apenas el usuario corrige un campo con error
    trackedNames.forEach(function(fName) {
        const el = form.elements[fName];
        if (!el) return;
        const handler = function() {
            if (el.classList.contains('is-invalid')) {
                const msg = validateSingleClientField(el);
                setFieldInvalidState(form, el, msg);
                refreshSummaryBanner();
            }
        };
        el.addEventListener('input', handler);
        el.addEventListener('change', handler);
    });

    form.addEventListener('submit', function(e) {
        let firstInvalidEl = null;
        const errorCountList = [];

        trackedNames.forEach(function(fName) {
            const el = form.elements[fName];
            if (!el) return;
            const errMsg = validateSingleClientField(el);
            setFieldInvalidState(form, el, errMsg);
            if (errMsg) {
                errorCountList.push(errMsg);
                if (!firstInvalidEl) firstInvalidEl = el;
            }
        });

        refreshSummaryBanner();

        if (errorCountList.length > 0) {
            // NO cerrar el drawer ni borrar los campos válidos
            e.preventDefault();
            e.stopPropagation();

            if (typeof showToast === 'function') {
                showToast('Revisa los ' + errorCountList.length + ' campo(s) marcados en rojo.', 'danger');
            }

            if (banner && body) {
                body.scrollTo({ top: 0, behavior: 'smooth' });
            }
            if (firstInvalidEl) {
                setTimeout(function() {
                    firstInvalidEl.focus({ preventScroll: true });
                }, 180);
            }
        }
    });
}

function openEdit(id, data){
    const editForm = document.getElementById('editForm');
    clearFormValidationState(editForm, 'editValidationBanner', 'editValidationList');

    editForm.setAttribute('action', '/clients/' + id);
    const idHidden = document.getElementById('e_client_id');
    if (idHidden) idHidden.value = id;

    document.getElementById('e_full_name').value  = data.full_name   || '';
    document.getElementById('e_phone').value      = data.phone       || '';
    document.getElementById('e_address').value    = data.address     || '';
    document.getElementById('e_spouse').value     = data.spouse_full_name || '';
    document.getElementById('e_occupation').value = data.occupation  || '';
    document.getElementById('e_birth').value      = data.birth_date  || '';
    document.getElementById('e_income').value     = data.monthly_income != null ? data.monthly_income : '';
    
    var ms = document.getElementById('e_marital');
    for(var i=0; i<ms.options.length; i++) {
        ms.options[i].selected = ms.options[i].value === (data.marital_status || '');
    }
    
    var g = data.guarantor || {};
    document.getElementById('e_gname').value    = g.full_name    || data.guarantor_full_name    || '';
    document.getElementById('e_gphone').value   = g.phone        || data.guarantor_phone        || '';
    document.getElementById('e_gaddress').value = g.address      || data.guarantor_address      || '';
    
    var gm = document.getElementById('e_gmarital');
    var gMaritalVal = g.marital_status || data.guarantor_marital_status || '';
    for(var i=0; i<gm.options.length; i++) {
        gm.options[i].selected = gm.options[i].value === gMaritalVal;
    }
    
    openDrawer('editClientDrawer');
}

// Digits-only phone restriction
document.querySelectorAll('.digits-only').forEach(function(el){
    el.addEventListener('input', function(){ this.value = this.value.replace(/\D/g,'').slice(0,10); });
});

const _clientPageListenerOpts = window.__mybPageSignal ? { signal: window.__mybPageSignal } : false;

(window.__mybOnReady || function(fn){ document.addEventListener('DOMContentLoaded', fn); })(function() {
    attachClientFormValidation('registerClientForm', 'registerValidationBanner', 'registerValidationList', 'registerDrawerBody');
    attachClientFormValidation('editForm', 'editValidationBanner', 'editValidationList', 'editDrawerBody');

    // Reabrir automáticamente el formulario si hubo error del servidor (sin perder datos escritos)
    @if($isCreateError)
        openDrawer('registerClientDrawer');
    @elseif($isEditError)
        openDrawer('editClientDrawer');
    @else
        // Abrir el drawer si viene desde Nuevo Préstamo (?open_register=1)
        const params = new URLSearchParams(window.location.search);
        if (params.get('open_register') === '1') {
            openDrawer('registerClientDrawer');
        }
    @endif
});

// Collapsible advanced filters
function toggleFilters() {
    const filters = document.getElementById('collapsibleFilters');
    const btn = document.getElementById('filterToggleBtn');
    if (filters && btn) {
        filters.classList.toggle('show');
        btn.classList.toggle('active');
    }
}

// ── Popovers flotantes de búsqueda por columna ──
function openColPopover(colKey, event) {
    if (event) {
        event.stopPropagation();
    }
    const popover = document.getElementById('popover_' + colKey);
    if (!popover) return;

    const wasOpen = popover.classList.contains('show');
    closeAllPopovers();

    if (!wasOpen) {
        popover.classList.add('show');
        const input = popover.querySelector('input, select');
        if (input) {
            setTimeout(function() {
                input.focus();
                if (input.select) input.select();
            }, 60);
        }
    }
}

function closeAllPopovers() {
    document.querySelectorAll('.col-filter-popover').forEach(function(p) {
        p.classList.remove('show');
    });
}

// Cerrar al hacer clic fuera
document.addEventListener('click', function(e) {
    if (!e.target.closest('.col-filter-popover') && !e.target.closest('.th-filterable')) {
        closeAllPopovers();
    }
}, _clientPageListenerOpts);

// Cerrar con Escape o Buscar con Enter
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAllPopovers();
    } else if (e.key === 'Enter' && e.target.closest('.col-filter-popover')) {
        closeAllPopovers();
    }
}, _clientPageListenerOpts);

function clearColFilter(colKey) {
    if (colKey === 'number') {
        const el = document.getElementById('col_filter_number');
        if (el) el.value = '';
    } else if (colKey === 'name') {
        const el = document.getElementById('col_filter_name');
        if (el) el.value = '';
    } else if (colKey === 'phone') {
        const el = document.getElementById('col_filter_phone');
        if (el) el.value = '';
    } else if (colKey === 'collector') {
        const el1 = document.getElementById('col_filter_collector');
        const el2 = document.getElementById('filterCollector');
        if (el1) el1.value = '';
        if (el2) el2.value = '';
    } else if (colKey === 'loan_status') {
        setColLoanStatus('');
    } else if (colKey === 'next_due') {
        const el1 = document.getElementById('col_filter_next_due');
        const el2 = document.getElementById('col_filter_next_due_text');
        if (el1) el1.value = '';
        if (el2) el2.value = '';
    }
    filterClients();
}

function setColLoanStatus(status) {
    const mainSel = document.getElementById('filterLoanStatus');
    if (mainSel) mainSel.value = status;
    document.querySelectorAll('.status-pill-btn').forEach(function(btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === status);
    });
    filterClients();
}

function syncCollectorFilter(val) {
    const mainSel = document.getElementById('filterCollector');
    if (mainSel) mainSel.value = val;
    filterClients();
}

function clearAllFilters() {
    const qEl = document.getElementById('clientSearch');
    if (qEl) qEl.value = '';

    const numEl = document.getElementById('col_filter_number');
    if (numEl) numEl.value = '';

    const nameEl = document.getElementById('col_filter_name');
    if (nameEl) nameEl.value = '';

    const phoneEl = document.getElementById('col_filter_phone');
    if (phoneEl) phoneEl.value = '';

    const colSel1 = document.getElementById('col_filter_collector');
    if (colSel1) colSel1.value = '';

    const colSel2 = document.getElementById('filterCollector');
    if (colSel2) colSel2.value = '';

    const loanSel = document.getElementById('filterLoanStatus');
    if (loanSel) loanSel.value = '';

    const marSel = document.getElementById('filterMarital');
    if (marSel) marSel.value = '';

    const dueEl1 = document.getElementById('col_filter_next_due');
    if (dueEl1) dueEl1.value = '';

    const dueEl2 = document.getElementById('col_filter_next_due_text');
    if (dueEl2) dueEl2.value = '';

    document.querySelectorAll('.status-pill-btn').forEach(function(btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === '');
    });

    closeAllPopovers();
    filterClients();
}

// ── Lógica Central de Filtrado ──
function filterClients() {
    const q = (document.getElementById('clientSearch')?.value || '').toLowerCase().trim();
    const colNumber = (document.getElementById('col_filter_number')?.value || '').toLowerCase().trim();
    const colName = (document.getElementById('col_filter_name')?.value || '').toLowerCase().trim();
    const colPhone = (document.getElementById('col_filter_phone')?.value || '').replace(/\D/g, '');
    const collector = document.getElementById('filterCollector')?.value || document.getElementById('col_filter_collector')?.value || '';
    const loanSt = document.getElementById('filterLoanStatus')?.value || '';
    const marital = document.getElementById('filterMarital')?.value || '';
    const nextDueDate = document.getElementById('col_filter_next_due')?.value || '';
    const nextDueText = (document.getElementById('col_filter_next_due_text')?.value || '').toLowerCase().trim();

    // Sincronizar selectores si cambiaron desde otro lugar
    const colSel = document.getElementById('col_filter_collector');
    if (colSel && colSel.value !== collector) {
        colSel.value = collector;
    }

    const rows = document.querySelectorAll('#clientsTable tbody tr[data-name]');
    const totalRows = rows.length;
    let visibleCount = 0;

    rows.forEach(function(row) {
        const rowNumber = row.getAttribute('data-number') || '';
        const rowName = row.getAttribute('data-name') || '';
        const rowPhone = row.getAttribute('data-phone') || '';
        const rowCollectorId = row.getAttribute('data-collector-id') || '';
        const rowCollectorName = row.getAttribute('data-collector-name') || '';
        const rowLoanStatus = row.getAttribute('data-loan-status') || '';
        const rowNextDue = row.getAttribute('data-next-due') || '';
        const rowMarital = row.getAttribute('data-marital-status') || '';

        // Búsqueda general
        const qMatch = !q || (rowNumber.includes(q) || rowName.includes(q) || rowPhone.includes(q) || rowCollectorName.includes(q));

        // Filtros específicos por columna
        const numberMatch = !colNumber || rowNumber.includes(colNumber);
        const nameMatch = !colName || rowName.includes(colName);
        const phoneMatch = !colPhone || rowPhone.includes(colPhone);

        let collectorMatch = true;
        if (collector === 'UNASSIGNED') {
            collectorMatch = !rowCollectorId;
        } else if (collector) {
            collectorMatch = (rowCollectorId === collector);
        }

        const loanMatch = !loanSt || (rowLoanStatus === loanSt);
        const maritalMatch = !marital || (rowMarital === marital);

        let dueMatch = true;
        if (nextDueDate) {
            dueMatch = (rowNextDue === nextDueDate);
        }
        if (dueMatch && nextDueText) {
            dueMatch = rowNextDue.includes(nextDueText);
        }

        if (qMatch && numberMatch && nameMatch && phoneMatch && collectorMatch && loanMatch && maritalMatch && dueMatch) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    // Fila de "No se encontraron clientes"
    const noResultsRow = document.getElementById('noResultsRow');
    if (noResultsRow) {
        noResultsRow.style.display = (visibleCount === 0 && totalRows > 0) ? '' : 'none';
    }

    // Actualizar indicador visual de filtros en cada columna (dot y clase .has-filter)
    function toggleColStatus(colKey, hasVal) {
        const th = document.getElementById('th_' + colKey);
        if (th) {
            th.classList.toggle('has-filter', hasVal);
        }
    }
    toggleColStatus('number', Boolean(colNumber));
    toggleColStatus('name', Boolean(colName));
    toggleColStatus('phone', Boolean(colPhone));
    toggleColStatus('collector', Boolean(collector));
    toggleColStatus('loan_status', Boolean(loanSt));
    toggleColStatus('next_due', Boolean(nextDueDate || nextDueText));

    // Renderizar Barra de Chips de Filtros Activos
    const activeBar = document.getElementById('activeFiltersBar');
    const chipsContainer = document.getElementById('activeFiltersChips');
    if (activeBar && chipsContainer) {
        chipsContainer.innerHTML = '';
        let activeFiltersList = [];

        if (q) {
            activeFiltersList.push({ label: `Búsqueda: "${q}"`, clear: () => { document.getElementById('clientSearch').value = ''; filterClients(); } });
        }
        if (colNumber) {
            activeFiltersList.push({ label: `N°: ${colNumber}`, clear: () => clearColFilter('number') });
        }
        if (colName) {
            activeFiltersList.push({ label: `Nombre: ${colName}`, clear: () => clearColFilter('name') });
        }
        if (colPhone) {
            activeFiltersList.push({ label: `Tel: ${colPhone}`, clear: () => clearColFilter('phone') });
        }
        if (collector) {
            let colText = 'Cobrador';
            const colSelEl = document.getElementById('filterCollector');
            if (colSelEl && colSelEl.selectedOptions[0]) {
                colText = colSelEl.selectedOptions[0].textContent.trim();
            }
            activeFiltersList.push({ label: `Cobrador: ${colText}`, clear: () => clearColFilter('collector') });
        }
        if (loanSt) {
            const stMap = { 'AL_CORRIENTE': 'Al corriente', 'ATRASADO': 'Atrasado', 'SIN_PRESTAMO': 'Sin préstamo' };
            activeFiltersList.push({ label: `Estado: ${stMap[loanSt] || loanSt}`, clear: () => clearColFilter('loan_status') });
        }
        if (nextDueDate || nextDueText) {
            activeFiltersList.push({ label: `Próx. pago: ${nextDueDate || nextDueText}`, clear: () => clearColFilter('next_due') });
        }
        if (marital) {
            activeFiltersList.push({ label: `Civil: ${marital}`, clear: () => { document.getElementById('filterMarital').value = ''; filterClients(); } });
        }

        if (activeFiltersList.length > 0) {
            activeFiltersList.forEach(function(item) {
                const chip = document.createElement('span');
                chip.className = 'filter-chip';
                const lblSpan = document.createElement('span');
                lblSpan.textContent = item.label;
                const rmBtn = document.createElement('button');
                rmBtn.type = 'button';
                rmBtn.className = 'filter-chip-remove';
                rmBtn.title = 'Quitar filtro';
                rmBtn.innerHTML = '&times;';
                rmBtn.addEventListener('click', item.clear);
                chip.appendChild(lblSpan);
                chip.appendChild(rmBtn);
                chipsContainer.appendChild(chip);
            });
            activeBar.style.display = 'flex';
        } else {
            activeBar.style.display = 'none';
        }
    }

    // Texto de cantidad de clientes
    const countDisplay = document.getElementById('clientsCountText');
    if (countDisplay) {
        if (visibleCount < totalRows) {
            countDisplay.textContent = `${visibleCount} de ${totalRows} cliente(s)`;
        } else {
            countDisplay.textContent = `${visibleCount} cliente(s)`;
        }
    }
}
</script>
@endpush