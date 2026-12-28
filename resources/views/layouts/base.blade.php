@php
    // Seiten ohne Anmeldung (Übersicht für Familie und Freunde) tragen das Design ihres Besitzers.
    $wbPublic = isset($themeUser);
    $wbUser = $themeUser ?? auth()->user();
    $wbTheme = $wbUser?->theme ?? 'blau';
    $wbMode = $wbUser?->appearance ?? 'system';
@endphp
<!DOCTYPE html>
<html lang="de" data-theme="{{ $wbTheme }}" data-mode="{{ $wbMode }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name') }}</title>

    @unless ($wbPublic)
        {{-- Die App selbst lässt sich installieren; eine geteilte Seite soll beim Öffnen nicht zur Anmeldung führen. --}}
        <link rel="manifest" href="/manifest.webmanifest">
    @endunless
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#f3f4f6">

    {{-- „System" vor dem ersten Zeichnen in hell oder dunkel auflösen. --}}
    <script>
        (function () {
            var root = document.documentElement;
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            function apply() {
                if (root.dataset.wbSystem === undefined && root.dataset.mode !== 'system') return;
                root.dataset.wbSystem = '1';
                root.dataset.mode = media.matches ? 'dunkel' : 'hell';
            }
            function tint() {
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) meta.content = getComputedStyle(root).getPropertyValue('--wb-bg').trim();
            }
            apply();
            media.addEventListener('change', function () { apply(); tint(); });
            document.addEventListener('DOMContentLoaded', tint);
            // Kommt die Seite beim Zurückgehen aus dem Seitenspeicher des Browsers, reagiert sie in der
            // installierten App auf dem iPhone nicht mehr auf Antippen. Dann frisch laden.
            window.addEventListener('pageshow', function (event) { if (event.persisted) window.location.reload(); });
            if ({{ $wbPublic ? 'false' : 'true' }} && 'serviceWorker' in navigator) {
                window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js'); });
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh">
    @yield('body')
</body>
</html>
