<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{--
            Dark/light theme-ийг Vue ачаалахаас өмнө тохируулна — эс бөгөөс
            хуудас нэг агшин цайвараар анивчаад (FOUC) дараа нь бараан руу
            шилждэг.
        --}}
        <script>
            (function () {
                try {
                    var saved = localStorage.getItem('manage-theme') || 'light';
                    var dark = saved === 'dark'
                        || (saved === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);

                    // Өнгөний багц — анхны будалтаас өмнө тавихгүй бол анивчина.
                    var accents = ['navy', 'emerald', 'violet', 'rose', 'cyan', 'slate'];
                    var accent = localStorage.getItem('manage-accent');
                    document.documentElement.dataset.accent = accents.indexOf(accent) === -1 ? 'navy' : accent;
                } catch (e) {}
            })();
        </script>

        {{-- Утсан дээр PWA апп — хөтөч + standalone --}}
        <meta name="theme-color" content="#1c55a5">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="manage">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">

        <title inertia>{{ config('app.name', 'manage дотоод систем') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
