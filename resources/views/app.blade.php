<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(0.986 0.007 85);
            }

            html.dark {
                background-color: oklch(0.19 0.03 262);
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.png" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="theme-color" content="#011756">

        {{-- What a pasted link shows in WhatsApp and elsewhere (read without JavaScript). --}}
        @php($preview = $page['props']['preview'] ?? [])
        @php($previewTitle = $preview['title'] ?? 'Leseli')
        @php($previewText = $preview['description'] ?? 'School management for Lesotho: applications, marks, report cards and parents in one place.')
        <meta name="description" content="{{ $previewText }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="Leseli">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="{{ $previewTitle }}">
        <meta property="og:description" content="{{ $previewText }}">
        @if (! empty($preview['image']))
            <meta property="og:image" content="{{ $preview['image'] }}">
            <meta name="twitter:card" content="summary">
        @else
            <meta property="og:image" content="{{ asset('images/leseli-og.jpg') }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="Leseli">
            <meta name="twitter:card" content="summary_large_image">
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- The school's own colours (built from validated hex values only). --}}
        <style id="school-theme">{!! $page['props']['theme']['css'] ?? '' !!}</style>

        <x-inertia::head>
            <title>{{ config('app.name', 'Leseli') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
