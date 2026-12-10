<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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

    {{-- ✅ Para scripts específicos por vista --}}
    @stack('scripts')
</body>
</html>




