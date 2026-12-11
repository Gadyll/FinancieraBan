@php
    $me = request()->attributes->get('mybank_verified_user') ?? session('mybank_user');
    $meId = is_array($me) ? (string) ($me['id'] ?? '') : '';
    $meRole = is_array($me) ? strtoupper((string) ($me['role'] ?? '')) : '';
    $meUsername = is_array($me) ? (string) ($me['username'] ?? '—') : '—';
    $isAdmin = ($meRole === 'ADMIN');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="Panel administrativo FinancieraBan - Gestión financiera">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="mybank-user-id" content="{{ $meId }}">
    <meta name="mybank-user-role" content="{{ $meRole }}">
    <meta name="mybank-username" content="{{ $meUsername }}">
    <title>@yield('title', 'MYBANK Admin')</title>
    {{-- Carga asíncrona no bloqueante de tipografía para First Paint instantáneo (0 ms bloqueo de red externa) --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap"></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        #navProgressBar {
            position: fixed; top: 0; left: 0; height: 3px; width: 0;
            background: linear-gradient(90deg, #0db88a, #7fffd4, #ffd580);
            z-index: 99999; opacity: 0; pointer-events: none;
            transition: width .16s ease, opacity .14s ease;
        }
    </style>
    <script>
        // Ciclo de vida limpio para scripts de cada vista durante navegación instantánea SPA/Turbo
        window.__mybCleanupCtrl = new AbortController();
        window.__mybPageSignal  = window.__mybCleanupCtrl.signal;
        window.__mybOnReady     = function(fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn, { once: true });
            } else {
                fn();
            }
        };
    </script>
</head>
<body>
<div id="navProgressBar"></div>
<div id="mybPageStyles">@stack('styles')</div>

{{-- ══════════════ TOPBAR ══════════════ --}}
<header class="topbar" id="mybTopbar">
    <div class="topbar-inner">

        {{-- Brand --}}
        <a href="{{ route('dashboard') }}" class="brand">
            <div class="brand-icon">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>
                </svg>
            </div>
            MYBANK
        </a>

        {{-- Hamburger (móvil) --}}
        <button class="nav-toggle" id="navToggle" type="button" aria-label="Menú">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>

        {{-- Navegación --}}
        <nav id="mainNav">
            <div class="mobile-nav-user">
                <div style="display:flex;align-items:center;gap:.5rem;min-width:0;">
                    <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="flex-shrink:0;">
                        <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                    </svg>
                    <span style="font-weight:800;font-size:.9rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $meUsername }}</span>
                </div>
                @if($isAdmin)
                    <span class="role-chip role-chip--admin" style="flex-shrink:0;">ADMIN</span>
                @else
                    <span class="role-chip role-chip--user" style="flex-shrink:0;">COBRADOR</span>
                @endif
            </div>
            <ul class="nav-links">
                <li>
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
                        </svg>
                        Dashboard
                    </a>
                </li>
                <li>
                    <a href="{{ route('clients.index') }}" class="{{ request()->routeIs('clients.*') ? 'active' : '' }}">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>
                        </svg>
                        Clientes
                    </a>
                </li>
                <li>
                    <a href="{{ route('loans.index') }}" class="{{ request()->routeIs('loans.*') ? 'active' : '' }}">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Préstamos
                    </a>
                </li>
                {{-- Menú de Usuarios — EXCLUSIVO ADMIN --}}
                @if($isAdmin)
                <li class="nav-admin-item">
                    <a href="{{ route('users.index') }}" class="{{ request()->routeIs('users.*') ? 'active' : '' }}">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                        </svg>
                        Usuarios
                        <span class="nav-admin-badge" title="Solo administrador">
                            <svg width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </span>
                    </a>
                </li>
                <li class="nav-admin-item">
                    <a href="{{ route('audit.index') }}" class="{{ request()->routeIs('audit.*') ? 'active' : '' }}">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Auditoría
                        <span class="nav-admin-badge" title="Solo administrador">
                            <svg width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </span>
                    </a>
                </li>
                @endif
            </ul>
        </nav>

        {{-- Usuario --}}
        <div class="topbar-user">
            <span class="user-chip">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                </svg>
                {{ $meUsername }}
            </span>
            @if($isAdmin)
                <span class="role-chip role-chip--admin" title="Administrador — acceso completo">
                    <svg width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    ADMIN
                </span>
            @else
                <span class="role-chip role-chip--user" title="Cobrador — acceso operativo">
                    <svg width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20v-1a5 5 0 015-5h6a5 5 0 015 5v1"/>
                    </svg>
                    COBRADOR
                </span>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn-logout" type="submit">
                    <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    Salir
                </button>
            </form>
        </div>

    </div>
</header>

{{-- ══════════════ MAIN ══════════════ --}}
@php
    $__mybFlashes = [];
    if (session('success')) $__mybFlashes[] = ['msg' => session('success'), 'type' => 'success'];
    if (session('ok'))      $__mybFlashes[] = ['msg' => session('ok'),      'type' => 'success'];
    if (session('error'))   $__mybFlashes[] = ['msg' => session('error'),   'type' => 'danger'];
    if (session('info'))    $__mybFlashes[] = ['msg' => session('info'),    'type' => 'info'];
    if (session('warning')) $__mybFlashes[] = ['msg' => session('warning'), 'type' => 'warning'];
    if ($errors->any()) {
        foreach ($errors->all() as $__eMsg) {
            $__mybFlashes[] = ['msg' => $__eMsg, 'type' => 'danger'];
        }
    }
@endphp
<main class="page" id="mybPageMain">
    <div id="mybFlashPayload" data-flashes='@json($__mybFlashes)' style="display:none;"></div>
    <div class="container">
        @if(session('ok'))
            <div style="background: rgba(18,169,138,.1); border: 1px solid rgba(18,169,138,.3); color: #0e8568; padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: .9rem; font-weight: 600;">
                {{ session('ok') }}
            </div>
        @endif

        @if(session('warning'))
            <div style="background: rgba(217,119,6,.1); border: 1px solid rgba(217,119,6,.32); color: #92400e; padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: .9rem; font-weight: 600; display: flex; align-items: center; gap: .55rem;">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" style="flex-shrink:0;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div style="background: rgba(224,58,58,.1); border: 1px solid rgba(224,58,58,.3); color: #c02020; padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: .9rem; font-weight: 600;">
                @foreach($errors->all() as $err)
                    <div style="margin-bottom: 4px;">{{ $err }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </div>
</main>

<div id="mybPageScripts">@stack('scripts')</div>
<div id="toastContainer" class="toast-container"></div>
<div id="drawerBackdrop" class="drawer-backdrop"></div>

<script>
// Global Toast & Drawer System (protegido contra re-declaración)
window.showToast = window.showToast || function(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    const toast = document.createElement('div');
    toast.className = `myb-toast toast-${type}`;
    
    let icon = '';
    if (type === 'success') {
        icon = `<svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>`;
    } else if (type === 'danger') {
        icon = `<svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>`;
    } else if (type === 'warning') {
        icon = `<svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>`;
    } else {
        icon = `<svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`;
    }
    
    toast.innerHTML = icon;
    const msgSpan = document.createElement('span');
    msgSpan.textContent = String(message ?? '');
    toast.appendChild(msgSpan);
    container.appendChild(toast);
    
    setTimeout(() => { toast.classList.add('show'); }, 10);
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => { toast.remove(); }, 300);
    }, 4500);
};

window.openDrawer = window.openDrawer || function(id) {
    const drawer = document.getElementById(id);
    const backdrop = document.getElementById('drawerBackdrop');
    if (!drawer) return;
    drawer.classList.add('open');
    if (backdrop) backdrop.classList.add('show');
};

window.closeDrawer = window.closeDrawer || function(id) {
    const drawer = document.getElementById(id);
    const backdrop = document.getElementById('drawerBackdrop');
    if (drawer) drawer.classList.remove('open');
    
    const openDrawers = document.querySelectorAll('.drawer.open');
    if (openDrawers.length === 0 && backdrop) {
        backdrop.classList.remove('show');
    }
};

window.revertConfirmButton = window.revertConfirmButton || function(btn) {
    if (btn && btn.classList.contains('btn-confirm-pending')) {
        btn.classList.remove('btn-confirm-pending');
        const orig = btn.getAttribute('data-original-html');
        if (orig !== null) btn.innerHTML = orig;
        btn.removeAttribute('data-original-html');
        delete btn.dataset.confirmTimer;
    }
};

window.consumeMybFlashes = window.consumeMybFlashes || function() {
    const el = document.getElementById('mybFlashPayload');
    if (!el) return;
    const raw = el.getAttribute('data-flashes');
    el.removeAttribute('data-flashes');
    if (!raw) return;
    try {
        const items = JSON.parse(raw);
        if (Array.isArray(items)) {
            items.forEach(it => {
                if (it && it.msg) window.showToast(it.msg, it.type || 'info');
            });
        }
    } catch {}
};

if (!window.__mybLayoutBooted) {
window.__mybLayoutBooted = true;
(function(){
    // Mobile Navigation Toggle
    var btn = document.getElementById('navToggle');
    var nav = document.getElementById('mainNav');
    if(btn && nav){
        btn.addEventListener('click', function(){
            nav.classList.toggle('open');
        });
        document.addEventListener('click', function(e){
            if(!nav.contains(e.target) && e.target !== btn && !btn.contains(e.target)){
                nav.classList.remove('open');
            }
        });
    }

    // ══════════════════════════════════════════════════════════════════
    // MyBankTurbo: Navegación SPA Instantánea (< 10 ms en pestañas cacheadas)
    // - Sin recarga completa del navegador ni parpadeo del Topbar/CSS
    // - Caché en memoria Stale-While-Revalidate + Prefetch secuencial (1 a la vez, nunca satura PHP)
    // - Cancelación inmediata (AbortController) e invalidación total en cualquier POST/PATCH/DELETE
    // ══════════════════════════════════════════════════════════════════
    const navProgress = document.getElementById('navProgressBar');
    const pageCache = new Map(); // url -> { html, ts }
    const CACHE_MAX_AGE_MS = 25000;
    const CACHE_STALE_MS   = 7000;
    const CACHE_MAX_ITEMS  = 16;

    let activeNavAbort = null;
    let activePrefetchAbort = null;
    let prefetchBusy = false;
    const prefetchQueue = [];
    let redirectingSessionSync = false;

    const AUTH_SYNC_CHANNEL_NAME = 'mybank_auth_sync';
    const AUTH_SYNC_STORAGE_KEY  = 'mybank_active_tab_auth';
    let authBroadcastChannel = null;
    try {
        if (typeof BroadcastChannel !== 'undefined') {
            authBroadcastChannel = new BroadcastChannel(AUTH_SYNC_CHANNEL_NAME);
        }
    } catch {}

    function getMetaContent(name) {
        const el = document.querySelector('meta[name="' + name + '"]');
        return el ? (el.getAttribute('content') || '') : '';
    }

    function getTabUserId() {
        return getMetaContent('mybank-user-id');
    }

    function getTabUserRole() {
        return getMetaContent('mybank-user-role').toUpperCase();
    }

    function getTabUsername() {
        return getMetaContent('mybank-username');
    }

    function getCsrfToken() {
        return getMetaContent('csrf-token');
    }

    function syncCsrfTokensInDom(newToken) {
        if (!newToken) return;
        const curCsrf = document.querySelector('meta[name="csrf-token"]');
        if (curCsrf) curCsrf.setAttribute('content', newToken);
        document.querySelectorAll('input[name="_token"]').forEach(inp => {
            inp.value = newToken;
        });
    }

    function broadcastTabAuthState(payload) {
        try {
            localStorage.setItem(AUTH_SYNC_STORAGE_KEY, JSON.stringify(payload));
        } catch {}
        try {
            if (authBroadcastChannel) authBroadcastChannel.postMessage(payload);
        } catch {}
    }

    function triggerHardSessionRedirect(targetUrl) {
        if (redirectingSessionSync) return;
        redirectingSessionSync = true;
        clearTurboCache();
        try { sessionStorage.setItem('myb_invalidate_turbo', '1'); } catch {}
        if (activeNavAbort) {
            try { activeNavAbort.abort(); } catch {}
            activeNavAbort = null;
        }
        window.location.replace(targetUrl || '/dashboard');
    }

    function handleExternalAuthSync(state) {
        if (!state || typeof state !== 'object' || redirectingSessionSync) return;
        if (state.auth === false) {
            triggerHardSessionRedirect('/login');
            return;
        }
        if (state.auth === true) {
            const incomingUid  = String(state.uid || '');
            const incomingRole = String(state.role || '').toUpperCase();
            const curUid       = getTabUserId();
            const curRole      = getTabUserRole();

            if ((incomingUid && curUid && incomingUid !== curUid) || (incomingRole && curRole && incomingRole !== curRole)) {
                triggerHardSessionRedirect('/dashboard');
            }
        }
    }

    if (authBroadcastChannel) {
        authBroadcastChannel.onmessage = function(ev) {
            handleExternalAuthSync(ev ? ev.data : null);
        };
    }

    window.addEventListener('storage', function(ev) {
        if (ev.key === AUTH_SYNC_STORAGE_KEY && ev.newValue) {
            try {
                handleExternalAuthSync(JSON.parse(ev.newValue));
            } catch {}
        }
    });

    // Anunciar a otras pestañas abiertas la identidad autenticada real de esta pestaña al cargar
    if (getTabUserId()) {
        broadcastTabAuthState({
            auth: true,
            uid: getTabUserId(),
            role: getTabUserRole(),
            username: getTabUsername(),
            ts: Date.now(),
        });
    }

    // Verificación ligera contra /session/status al volver a enfocar o mostrar una pestaña en segundo plano
    let lastStatusCheckTs = Date.now();
    let statusCheckInFlight = false;

    async function verifyLiveSessionStatus(force) {
        if (redirectingSessionSync || statusCheckInFlight) return;
        const now = Date.now();
        if (!force && (now - lastStatusCheckTs) < 2500) return;
        lastStatusCheckTs = now;
        statusCheckInFlight = true;

        try {
            const resp = await fetch('/session/status', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data && data.csrf_token) {
                syncCsrfTokensInDom(data.csrf_token);
            }
            if (!data || data.authenticated === false) {
                broadcastTabAuthState({ auth: false, ts: Date.now() });
                triggerHardSessionRedirect('/login');
                return;
            }
            const serverUid  = String(data.user_id ?? '');
            const serverRole = String(data.role ?? '').toUpperCase();
            if ((serverUid && getTabUserId() && serverUid !== getTabUserId()) ||
                (serverRole && getTabUserRole() && serverRole !== getTabUserRole())) {
                triggerHardSessionRedirect('/dashboard');
            }
        } catch {
            // Ignorar fallos transitorios de conectividad
        } finally {
            statusCheckInFlight = false;
        }
    }

    document.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'visible') {
            verifyLiveSessionStatus(false);
        }
    });
    window.addEventListener('focus', function() {
        verifyLiveSessionStatus(false);
    });

    function inspectResponseSessionGuard(resp, fallbackRedirect) {
        const authRedirect = resp.headers.get('X-MyBank-Auth-Redirect');
        const respUid      = resp.headers.get('X-MyBank-User-Id') || '';
        const respRole     = (resp.headers.get('X-MyBank-User-Role') || '').toUpperCase();
        const finalUrl     = resp.url || '';

        if (resp.status === 401 || finalUrl.includes('/login')) {
            broadcastTabAuthState({ auth: false, ts: Date.now() });
            triggerHardSessionRedirect(authRedirect || '/login');
            return true;
        }

        if (resp.status === 409 || resp.status === 403 || resp.status === 419 || authRedirect) {
            triggerHardSessionRedirect(authRedirect || fallbackRedirect || '/dashboard');
            return true;
        }

        if ((respUid && getTabUserId() && respUid !== getTabUserId()) ||
            (respRole && getTabUserRole() && respRole !== getTabUserRole())) {
            triggerHardSessionRedirect('/dashboard');
            return true;
        }

        return false;
    }

    function startProgress() {
        if (!navProgress) return;
        navProgress.style.transition = 'none';
        navProgress.style.width = '18%';
        navProgress.style.opacity = '1';
        requestAnimationFrame(() => {
            navProgress.style.transition = 'width .22s ease, opacity .15s ease';
            navProgress.style.width = '76%';
        });
    }

    function finishProgress() {
        if (!navProgress) return;
        navProgress.style.width = '100%';
        setTimeout(() => {
            navProgress.style.opacity = '0';
            setTimeout(() => { navProgress.style.width = '0'; }, 140);
        }, 90);
    }

    function normalizeCacheKey(rawUrl) {
        try {
            const u = new URL(rawUrl, window.location.origin);
            u.hash = '';
            return u.href;
        } catch {
            return rawUrl;
        }
    }

    function storeCache(url, html) {
        const key = normalizeCacheKey(url);
        if (pageCache.has(key)) pageCache.delete(key);
        pageCache.set(key, { html, ts: Date.now() });
        if (pageCache.size > CACHE_MAX_ITEMS) {
            const oldestKey = pageCache.keys().next().value;
            pageCache.delete(oldestKey);
        }
    }

    function clearTurboCache() {
        pageCache.clear();
        prefetchQueue.length = 0;
        if (activePrefetchAbort) {
            activePrefetchAbort.abort();
            activePrefetchAbort = null;
        }
    }
    window.MyBankTurbo = {
        clearCache: clearTurboCache,
        visit: function(url) { return navigateTurbo(url, true); }
    };

    // Si venimos de una redirección tras POST/PATCH/DELETE, asegurar caché limpia
    try {
        if (sessionStorage.getItem('myb_invalidate_turbo') === '1') {
            sessionStorage.removeItem('myb_invalidate_turbo');
            clearTurboCache();
        }
    } catch {}

    function updateNavActiveTab(targetUrl) {
        let pathname = '/';
        try { pathname = new URL(targetUrl, window.location.origin).pathname; } catch {}
        document.querySelectorAll('.nav-links a').forEach(a => {
            let linkPath = '';
            try { linkPath = new URL(a.href, window.location.origin).pathname; } catch {}
            if (!linkPath) return;
            const isMatch = (linkPath === '/dashboard')
                ? pathname === '/dashboard'
                : (pathname === linkPath || pathname.startsWith(linkPath + '/'));
            a.classList.toggle('active', isMatch);
        });
        if (nav) nav.classList.remove('open');
    }

    function isTurboEligibleLink(a) {
        if (!a || !a.href) return false;
        if (a.target && a.target !== '_self') return false;
        if (a.hasAttribute('download') || a.hasAttribute('data-no-turbo')) return false;
        let u;
        try { u = new URL(a.href, window.location.origin); } catch { return false; }
        if (u.origin !== window.location.origin) return false;
        if (u.pathname.startsWith('/logout') || u.pathname.includes('/ticket')) return false;
        if (u.pathname === window.location.pathname && u.search === window.location.search && u.hash) return false;
        return true;
    }

    function executeScriptsInContainer(container) {
        if (!container) return;
        const scripts = Array.from(container.querySelectorAll('script'));
        scripts.forEach(oldScript => {
            const fresh = document.createElement('script');
            Array.from(oldScript.attributes).forEach(attr => fresh.setAttribute(attr.name, attr.value));
            fresh.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(fresh, oldScript);
        });
    }

    function renderHtmlDocument(htmlText, finalUrl, pushHistory, isSilentRevalidate) {
        const parser = new DOMParser();
        const doc = parser.parseFromString(htmlText, 'text/html');
        const newMain    = doc.getElementById('mybPageMain');
        const newStyles  = doc.getElementById('mybPageStyles');
        const newScripts = doc.getElementById('mybPageScripts');

        if (!newMain) {
            if (!isSilentRevalidate) window.location.href = finalUrl;
            return false;
        }

        // Si es revalidación silenciosa en segundo plano y el usuario tiene un drawer abierto o está escribiendo, no tocar el DOM activo
        if (isSilentRevalidate) {
            const activeEl = document.activeElement;
            const userTyping = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.tagName === 'SELECT');
            const drawerOpen = document.querySelector('.drawer.open');
            if (userTyping || drawerOpen) return false;
            const curMain = document.getElementById('mybPageMain');
            if (curMain && curMain.innerHTML === newMain.innerHTML) return false;
        }

        // 1. Limpiar listeners de nivel documento de la vista anterior
        if (window.__mybCleanupCtrl) {
            window.__mybCleanupCtrl.abort();
        }
        window.__mybCleanupCtrl = new AbortController();
        window.__mybPageSignal  = window.__mybCleanupCtrl.signal;

        // 2. Cerrar drawers/backdrops y menús flotantes abiertos al cambiar de página
        if (!isSilentRevalidate) {
            document.querySelectorAll('.drawer.open').forEach(d => d.classList.remove('open'));
            const bd = document.getElementById('drawerBackdrop');
            if (bd) bd.classList.remove('show');
            closeAllMeatballMenus();
        }

        // 3. Verificar que el HTML recibido pertenezca al mismo usuario y rol que el Topbar activo
        const docUidMeta  = doc.querySelector('meta[name="mybank-user-id"]');
        const docRoleMeta = doc.querySelector('meta[name="mybank-user-role"]');
        const docUid      = docUidMeta ? (docUidMeta.getAttribute('content') || '') : '';
        const docRole     = docRoleMeta ? (docRoleMeta.getAttribute('content') || '').toUpperCase() : '';

        if ((docUid && getTabUserId() && docUid !== getTabUserId()) ||
            (docRole && getTabUserRole() && docRole !== getTabUserRole())) {
            triggerHardSessionRedirect('/dashboard');
            return false;
        }

        // 4. Sincronizar CSRF token y <title>
        const newCsrf = doc.querySelector('meta[name="csrf-token"]');
        if (newCsrf) syncCsrfTokensInDom(newCsrf.getAttribute('content') || '');
        if (doc.title) document.title = doc.title;

        // 4. Intercambiar estilos, contenido principal y scripts de la vista
        const curStyles  = document.getElementById('mybPageStyles');
        const curMain    = document.getElementById('mybPageMain');
        const curScripts = document.getElementById('mybPageScripts');

        if (curStyles)  curStyles.innerHTML  = newStyles  ? newStyles.innerHTML  : '';
        if (curMain)    curMain.innerHTML    = newMain.innerHTML;
        if (curScripts) curScripts.innerHTML = newScripts ? newScripts.innerHTML : '';

        updateNavActiveTab(finalUrl);

        if (pushHistory && normalizeCacheKey(window.location.href) !== normalizeCacheKey(finalUrl)) {
            window.history.pushState({ turbo: true, url: finalUrl }, doc.title || '', finalUrl);
        }

        if (!isSilentRevalidate) {
            window.scrollTo(0, 0);
        }

        // 5. Ejecutar scripts de la nueva vista (tanto en contenedor principal como en bloque de scripts)
        executeScriptsInContainer(curMain);
        executeScriptsInContainer(curScripts);

        // 6. Mostrar notificaciones flash si vienen en la respuesta
        if (!isSilentRevalidate && typeof window.consumeMybFlashes === 'function') {
            window.consumeMybFlashes();
        }

        return true;
    }

    async function fetchTurboHtml(targetUrl, signal, isRevalidate) {
        const resp = await fetch(targetUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            signal,
            headers: {
                'Accept': 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-MyBank-Turbo': '1',
                'X-MyBank-Tab-User': getTabUserId(),
                'X-MyBank-Tab-Role': getTabUserRole(),
                ...(isRevalidate ? { 'X-MyBank-Revalidate': '1' } : {}),
            },
        });
        if (inspectResponseSessionGuard(resp, '/dashboard')) {
            return { redirected: true };
        }
        const finalUrl = resp.url || targetUrl;
        if (!resp.ok) return null;
        const html = await resp.text();
        return { html, finalUrl, redirected: false };
    }

    async function navigateTurbo(targetUrl, pushHistory = true) {
        if (redirectingSessionSync) return;
        const key = normalizeCacheKey(targetUrl);

        // Cancelar cualquier prefetch o navegación previa en vuelo para no encolar peticiones en PHP
        if (activePrefetchAbort) {
            activePrefetchAbort.abort();
            activePrefetchAbort = null;
        }
        if (activeNavAbort) {
            activeNavAbort.abort();
            activeNavAbort = null;
        }

        updateNavActiveTab(targetUrl);

        const cached = pageCache.get(key);
        const now = Date.now();

        // HIT EN MEMORIA: Transición instantánea en < 5 ms!
        if (cached && (now - cached.ts) < CACHE_MAX_AGE_MS) {
            renderHtmlDocument(cached.html, targetUrl, pushHistory, false);

            // Si la copia tiene > 7 s, revalidar silenciosamente en segundo plano
            if ((now - cached.ts) > CACHE_STALE_MS) {
                const bgCtrl = new AbortController();
                activePrefetchAbort = bgCtrl;
                fetchTurboHtml(targetUrl, bgCtrl.signal, true)
                    .then(res => {
                        if (!res || res.redirected || !res.html) return;
                        storeCache(res.finalUrl, res.html);
                        if (normalizeCacheKey(window.location.href) === normalizeCacheKey(res.finalUrl)) {
                            renderHtmlDocument(res.html, res.finalUrl, false, true);
                        }
                    })
                    .catch(() => {});
            }
            return;
        }

        // MISS: Navegación por fetch reutilizando conexión HTTP keep-alive sin recargar layout
        startProgress();
        const navCtrl = new AbortController();
        activeNavAbort = navCtrl;

        try {
            const res = await fetchTurboHtml(targetUrl, navCtrl.signal, false);
            if (res && res.redirected) {
                return;
            }
            if (!res || !res.html) {
                if (!navCtrl.signal.aborted && !redirectingSessionSync) window.location.href = targetUrl;
                return;
            }
            storeCache(res.finalUrl, res.html);
            renderHtmlDocument(res.html, res.finalUrl, pushHistory, false);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (!redirectingSessionSync) window.location.href = targetUrl;
        } finally {
            if (activeNavAbort === navCtrl) {
                activeNavAbort = null;
                finishProgress();
            }
        }
    }

    // Cola de Prefetch estrictamente secuencial (1 petición a la vez, nunca compite con clicks reales)
    async function drainPrefetchQueue() {
        if (prefetchBusy || activeNavAbort) return;
        prefetchBusy = true;
        while (prefetchQueue.length > 0 && !activeNavAbort) {
            const nextUrl = prefetchQueue.shift();
            const key = normalizeCacheKey(nextUrl);
            const cached = pageCache.get(key);
            if (cached && (Date.now() - cached.ts) < CACHE_MAX_AGE_MS) continue;

            const ctrl = new AbortController();
            activePrefetchAbort = ctrl;
            try {
                const res = await fetchTurboHtml(nextUrl, ctrl.signal, false);
                if (res && res.redirected) break;
                if (res && res.html) {
                    storeCache(res.finalUrl, res.html);
                }
            } catch {
                // Cancelado por click del usuario o red ocupada
                break;
            } finally {
                if (activePrefetchAbort === ctrl) activePrefetchAbort = null;
            }
            // Pequeña pausa para dejar libre el hilo del servidor entre prefetches
            await new Promise(r => setTimeout(r, 120));
        }
        prefetchBusy = false;
    }

    function enqueuePrefetch(url, highPriority = false) {
        const key = normalizeCacheKey(url);
        if (key === normalizeCacheKey(window.location.href)) return;
        const cached = pageCache.get(key);
        if (cached && (Date.now() - cached.ts) < CACHE_MAX_AGE_MS) return;

        const existingIdx = prefetchQueue.indexOf(key);
        if (existingIdx !== -1) prefetchQueue.splice(existingIdx, 1);

        if (highPriority) {
            prefetchQueue.unshift(key);
        } else {
            prefetchQueue.push(key);
        }
        drainPrefetchQueue();
    }

    // Guardar la página inicial actual en caché de memoria inmediatamente
    storeCache(window.location.href, document.documentElement.outerHTML);

    // Pre-calentar en segundo plano las pestañas principales una por una tras estabilizarse la carga inicial
    setTimeout(() => {
        document.querySelectorAll('.nav-links a:not(.active)').forEach(a => {
            if (isTurboEligibleLink(a)) enqueuePrefetch(a.href, false);
        });
    }, 650);

    // Prefetch prioritario apenas el cursor entra o presiona un enlace interno
    let hoverTimer = null;
    document.addEventListener('pointerover', (e) => {
        const a = e.target.closest('a[href]');
        if (!isTurboEligibleLink(a)) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => enqueuePrefetch(a.href, true), 55);
    }, { passive: true });

    document.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        const a = e.target.closest('a[href]');
        if (isTurboEligibleLink(a)) enqueuePrefetch(a.href, true);
    }, { passive: true });

    // Interceptar clicks en enlaces internos para cambio instantáneo sin recarga
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!isTurboEligibleLink(a)) return;
        e.preventDefault();
        navigateTurbo(a.href, true);
    });

    // Envío asíncrono sin recarga completa para formularios POST/PATCH/DELETE (ej. activar/desactivar cobradores, editar, borrar)
    async function submitFormTurbo(form) {
        if (!form || form.dataset.submitting === '1') return;
        const rawAction = form.getAttribute('action') || window.location.href;
        let actionUrl;
        try { actionUrl = new URL(rawAction, window.location.origin); } catch { form.submit(); return; }

        if (actionUrl.origin !== window.location.origin || actionUrl.pathname.startsWith('/logout') || actionUrl.pathname.startsWith('/login')) {
            form.submit();
            return;
        }

        form.dataset.submitting = '1';
        clearTurboCache();
        closeAllMeatballMenus();
        startProgress();

        if (activeNavAbort) {
            activeNavAbort.abort();
            activeNavAbort = null;
        }
        const submitCtrl = new AbortController();
        activeNavAbort = submitCtrl;

        try {
            const fd = new FormData(form);
            const activeCsrf = getCsrfToken();
            if (activeCsrf) {
                fd.set('_token', activeCsrf);
            }
            const tabUid  = getTabUserId();
            const tabRole = getTabUserRole();
            if (tabUid)  fd.set('_tab_user_id', tabUid);
            if (tabRole) fd.set('_tab_user_role', tabRole);

            const resp = await fetch(actionUrl.href, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                cache: 'no-store',
                signal: submitCtrl.signal,
                headers: {
                    'Accept': 'text/html, application/xhtml+xml',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-MyBank-Turbo': '1',
                    'X-CSRF-TOKEN': activeCsrf,
                    'X-MyBank-Tab-User': tabUid,
                    'X-MyBank-Tab-Role': tabRole,
                },
            });

            if (inspectResponseSessionGuard(resp, '/dashboard')) {
                return;
            }

            const finalUrl = resp.url || window.location.href;
            const html = await resp.text();
            if (resp.status >= 500) {
                window.showToast('Ocurrió un error en el servidor. Intenta nuevamente.', 'danger');
                return;
            }

            const swapped = renderHtmlDocument(html, finalUrl, true, false);
            if (swapped) {
                storeCache(finalUrl, html);
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (!redirectingSessionSync) {
                form.removeAttribute('data-submitting');
                form.submit();
            }
        } finally {
            form.removeAttribute('data-submitting');
            if (activeNavAbort === submitCtrl) {
                activeNavAbort = null;
                finishProgress();
            }
        }
    }

    // Interceptar formularios: GET y POST/PATCH/DELETE navegan vía Turbo sin perder interactividad
    // IMPORTANTE: usar siempre form.getAttribute('action') para evitar DOM Clobbering cuando un campo se llama name="action"
    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target;
        if (!form || form.tagName !== 'FORM' || form.hasAttribute('data-no-turbo')) return;

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        const rawActionAttr = form.getAttribute('action');
        let actionUrl;
        try {
            actionUrl = new URL(rawActionAttr ? rawActionAttr : window.location.pathname, window.location.origin);
        } catch {
            return;
        }
        if (actionUrl.origin !== window.location.origin) return;

        if (method === 'GET') {
            e.preventDefault();
            const fd = new FormData(form);
            const params = new URLSearchParams();
            for (const [k, v] of fd.entries()) {
                if (typeof v === 'string' && v.trim() !== '') {
                    params.append(k, v);
                }
            }
            actionUrl.search = params.toString();
            navigateTurbo(actionUrl.href, true);
        } else {
            if (actionUrl.pathname.startsWith('/logout') || actionUrl.pathname.startsWith('/login')) {
                if (actionUrl.pathname.startsWith('/logout')) {
                    broadcastTabAuthState({ auth: false, ts: Date.now() });
                }
                clearTurboCache();
                try { sessionStorage.setItem('myb_invalidate_turbo', '1'); } catch {}
                startProgress();
                return;
            }
            e.preventDefault();
            submitFormTurbo(form);
        }
    });

    // Soporte completo para botones Atrás / Adelante del navegador
    window.addEventListener('popstate', () => {
        navigateTurbo(window.location.href, false);
    });
    window.addEventListener('pageshow', (ev) => {
        if (navProgress) {
            navProgress.style.width = '0';
            navProgress.style.opacity = '0';
        }
        if (ev && ev.persisted) {
            verifyLiveSessionStatus(true);
        }
    });

    // Drawer Backdrop click to close all drawers
    const backdrop = document.getElementById('drawerBackdrop');
    if (backdrop) {
        backdrop.addEventListener('click', () => {
            document.querySelectorAll('.drawer.open').forEach(drawer => {
                drawer.classList.remove('open');
            });
            backdrop.classList.remove('show');
        });
    }

    // Global Event Listener for Dropdowns, Mobile Keyboard Focus, and Confirmations
    function closeAllMeatballMenus() {
        document.querySelectorAll('.meatball-dropdown.show').forEach(d => {
            d.classList.remove('show', 'is-fixed');
            d.style.top = '';
            d.style.left = '';
            const m = d.closest('.meatball-menu');
            if (m) m.classList.remove('active');
        });
    }

    window.addEventListener('scroll', closeAllMeatballMenus, { passive: true });
    window.addEventListener('resize', closeAllMeatballMenus, { passive: true });

    // En teléfonos (iOS/Android), centrar suavemente el campo activo dentro del drawer al abrirse el teclado
    document.addEventListener('focusin', function(e) {
        const el = e.target;
        if (!el || !el.matches('input, select, textarea')) return;
        const drawerBody = el.closest('.drawer-body');
        if (drawerBody && window.innerWidth <= 860) {
            setTimeout(() => {
                try { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch {}
            }, 260);
        }
    });

    document.addEventListener('click', function(e) {
        // Meatball Menu Dropdown (posicionamiento fijo inteligente para nunca cortarse dentro de tablas con scroll)
        const meatBtn = e.target.closest('.meatball-btn');
        if (meatBtn) {
            e.preventDefault();
            e.stopPropagation();
            const menu = meatBtn.closest('.meatball-menu');
            const dropdown = menu.querySelector('.meatball-dropdown');
            const wasOpen = dropdown.classList.contains('show');

            closeAllMeatballMenus();

            if (!wasOpen) {
                dropdown.classList.add('show', 'is-fixed');
                menu.classList.add('active');

                const btnRect = meatBtn.getBoundingClientRect();
                const ddWidth = dropdown.offsetWidth || 190;
                const ddHeight = dropdown.offsetHeight || 160;
                const pad = 12;

                let left = btnRect.right - ddWidth;
                if (left < pad) left = pad;
                if (left + ddWidth > window.innerWidth - pad) {
                    left = Math.max(pad, window.innerWidth - ddWidth - pad);
                }

                let top = btnRect.bottom + 6;
                if (top + ddHeight > window.innerHeight - pad && btnRect.top - ddHeight - 6 >= pad) {
                    top = btnRect.top - ddHeight - 6;
                } else if (top + ddHeight > window.innerHeight - pad) {
                    top = Math.max(pad, window.innerHeight - ddHeight - pad);
                }

                dropdown.style.left = `${Math.round(left)}px`;
                dropdown.style.top  = `${Math.round(top)}px`;
            }
            return;
        }
        
        // Close dropdowns if click is outside
        if (!e.target.closest('.meatball-dropdown')) {
            closeAllMeatballMenus();
        }

        // Inline Confirm Buttons
        const confirmBtn = e.target.closest('.btn-confirm');
        if (confirmBtn) {
            if (!confirmBtn.classList.contains('btn-confirm-pending')) {
                // First click - show confirmation state
                e.preventDefault();
                e.stopPropagation();
                
                const originalHtml = confirmBtn.innerHTML;
                const confirmText = confirmBtn.getAttribute('data-confirm-text') || '¿Confirmar?';
                
                confirmBtn.setAttribute('data-original-html', originalHtml);
                confirmBtn.classList.add('btn-confirm-pending');
                confirmBtn.innerHTML = `<svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" style="margin-right: 4px; display: inline-block; vertical-align: middle;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>${confirmText}`;
                
                const timer = setTimeout(() => {
                    revertConfirmButton(confirmBtn);
                }, 4000);
                
                confirmBtn.dataset.confirmTimer = timer;
            } else {
                // Second click - ejecutar envío único sin doble submit
                e.preventDefault();
                e.stopPropagation();
                const timer = confirmBtn.dataset.confirmTimer;
                if (timer) clearTimeout(timer);
                revertConfirmButton(confirmBtn);

                const form = confirmBtn.closest('form');
                if (form) {
                    if (form.hasAttribute('data-no-turbo')) {
                        clearTurboCache();
                        try { sessionStorage.setItem('myb_invalidate_turbo', '1'); } catch {}
                        startProgress();
                        form.submit();
                    } else {
                        submitFormTurbo(form);
                    }
                }
            }
        }
    });

    // Procesar mensajes flash en la carga inicial
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.consumeMybFlashes(), { once: true });
    } else {
        window.consumeMybFlashes();
    }
})();
}
</script>
</body>
</html>
