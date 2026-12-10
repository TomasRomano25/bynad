@php
    // Analytics solo en las paginas publicas: las de la app llevan el detalle
    // de la plata de cada familia en la URL y no tienen por que viajar a Google.
    $publicPage = collect(['Landing/', 'Auth/', 'Welcome'])
        ->contains(fn ($prefix) => str_starts_with($page['component'] ?? '', $prefix));

    $gaId = config('services.google.analytics_id');
    $searchConsole = config('services.google.site_verification');

    // Cada pagina publica manda su propio titulo y descripcion; el resto usa
    // estos valores por defecto.
    $seo = $page['props']['seo'] ?? [];
    $title = $seo['title'] ?? config('app.name', 'Bynad Finance');
    $description = $seo['description']
        ?? 'Bynad es una app de finanzas familiares: lleva cuentas, tarjetas, gastos e ingresos en pesos y dolares, con objetivos y reportes que te dicen donde se va la plata.';
    $ogType = $seo['type'] ?? 'website';
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ $title }}</title>

        {{-- Lo que Google y las redes leen cuando no hay un valor por pagina --}}
        <meta name="description" content="{{ $description }}" inertia>
        <link rel="canonical" href="{{ url()->current() }}" inertia>
        <meta property="og:site_name" content="Bynad">
        <meta property="og:type" content="{{ $ogType }}" inertia>
        <meta property="og:title" content="{{ $title }}" inertia>
        <meta property="og:description" content="{{ $description }}" inertia>
        <meta property="og:url" content="{{ url()->current() }}" inertia>
        <meta property="og:image" content="{{ url('/og.png') }}" inertia>
        <meta property="og:locale" content="es_AR">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="theme-color" content="#4f46e5">

        @if ($searchConsole)
            {{-- Verificacion de Google Search Console --}}
            <meta name="google-site-verification" content="{{ $searchConsole }}">
        @endif

        <link rel="icon" href="/logo.svg" type="image/svg+xml">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @if ($gaId && $publicPage && app()->environment('production'))
            <!-- Google Analytics 4 -->
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                gtag('js', new Date());
                gtag('config', '{{ $gaId }}', { anonymize_ip: true });
            </script>
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
