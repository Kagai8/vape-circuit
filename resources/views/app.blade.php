<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <meta name="theme-color" content="#FFFFFF" />
        <meta name="color-scheme" content="light" />

        @php
            $siteSeo = app(\App\Services\Content\ContentService::class)->seo();
            $ga4Id = preg_match('/^G-[A-Z0-9]{4,20}$/', strtoupper((string) $siteSeo['ga4_id'])) === 1
                ? strtoupper((string) $siteSeo['ga4_id'])
                : null;
        @endphp

        @if ($siteSeo['gsc_verification'] !== '')
            <meta name="google-site-verification" content="{{ $siteSeo['gsc_verification'] }}" />
        @endif

        <title inertia>{{ config('app.name', 'Vape Circuit') }}</title>

        @if ($ga4Id !== null)
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag() { window.dataLayer.push(arguments); }
                gtag('js', new Date());
                gtag('config', @json($ga4Id), { send_page_view: false });
            </script>
        @endif

        <link rel="icon" href="/favicon.ico" sizes="any" />
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png" />
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png" />
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
        <link rel="manifest" href="/site.webmanifest" />

        <link
            rel="preload"
            href="/fonts/inter-tight-latin-variable-normal.woff2"
            as="font"
            type="font/woff2"
            crossorigin
        />
        <link
            rel="preload"
            href="/fonts/instrument-sans-latin-400-normal.woff2"
            as="font"
            type="font/woff2"
            crossorigin
        />
        <link
            rel="preload"
            href="/fonts/space-grotesk-latin-700-normal.woff2"
            as="font"
            type="font/woff2"
            crossorigin
        />

        <style>
            html {
                background-color: #ffffff;
            }
        </style>

        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
