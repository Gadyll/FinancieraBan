<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'MYBANK')</title>
    <script>
        // Evita en Windows el retraso de ~2,000 ms por resolución IPv6 [::1] de "localhost" antes de iniciar sesión
        if (window.location.hostname === 'localhost') {
            window.location.replace(window.location.href.replace('//localhost', '//127.0.0.1'));
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap"></noscript>

    {{-- ✅ Vite (con fallback si no hay build) --}}
    @php
        $manifest = public_path('build/manifest.json');
    @endphp

    @if(file_exists($manifest))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        {{-- Fallback sin Vite build (evita ViteManifestNotFoundException) --}}
        <link rel="stylesheet" href="{{ asset('fallback/app.css') }}">
        <script defer src="{{ asset('fallback/app.js') }}"></script>
    @endif

    {{-- ✅ Para estilos específicos por vista (login) --}}
    @stack('styles')
</head>
<body>
    <main>
        @yield('content')
    </main>

    {{-- Para scripts específicos por vista --}}
    @stack('scripts')
    <script>
    (function() {
        var CHANNEL_NAME = 'mybank_auth_sync';
        var STORAGE_KEY  = 'mybank_active_tab_auth';
        var bc = null;
        try {
            if (typeof BroadcastChannel !== 'undefined') {
                bc = new BroadcastChannel(CHANNEL_NAME);
            }
        } catch (e) {}

        // Al renderizarse /login en el servidor, la cookie compartida no tiene sesión activa:
        // notificar a cualquier otra pestaña abierta para que cierre de inmediato sin quedar desincronizada.
        var logoutPayload = { auth: false, ts: Date.now() };
        try {
            var prevRaw = localStorage.getItem(STORAGE_KEY);
            var prev = prevRaw ? JSON.parse(prevRaw) : null;
            if ((prev && prev.auth === true) || window.location.search.indexOf('logged_out=1') !== -1) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(logoutPayload));
                if (bc) bc.postMessage(logoutPayload);
            }
        } catch (e) {}

        // Si el usuario inicia sesión en otra pestaña mientras esta pantalla de login sigue abierta,
        // sincronizar automáticamente al Dashboard y evitar errores CSRF (419) por formulario obsoleto.
        function onExternalLogin(state) {
            if (state && state.auth === true) {
                window.location.replace('/dashboard');
            }
        }
        if (bc) {
            bc.onmessage = function(ev) { onExternalLogin(ev ? ev.data : null); };
        }
        window.addEventListener('storage', function(ev) {
            if (ev.key === STORAGE_KEY && ev.newValue) {
                try { onExternalLogin(JSON.parse(ev.newValue)); } catch (e) {}
            }
        });
        window.addEventListener('focus', function() {
            fetch('/session/status', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.ok ? r.json() : null; })
            .then(function(data) {
                if (!data) return;
                if (data.authenticated === true) {
                    window.location.replace('/dashboard');
                    return;
                }
                if (data.csrf_token) {
                    var meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta) meta.setAttribute('content', data.csrf_token);
                    document.querySelectorAll('input[name="_token"]').forEach(function(inp) {
                        inp.value = data.csrf_token;
                    });
                }
            })
            .catch(function() {});
        });
    })();
    </script>
</body>
</html>




