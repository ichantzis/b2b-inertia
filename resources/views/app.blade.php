<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1">

    <title inertia>{{ config('app.name', 'Laravel') }}</title>

    @php($shop = $page['props']['shop'] ?? [])
    @php($fonts = $shop['fonts'] ?? null)

    <!-- Fonts: the shop's body and heading fonts (App\Services\ShopFonts), Inter by default -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link id="shop-fonts" href="{{ $fonts['stylesheet'] ?? \App\Services\ShopFonts::stylesheetUrl([\App\Services\ShopFonts::DEFAULT]) }}" rel="stylesheet">

    @if (! empty($shop['favicon']))
        <link rel="icon" href="{{ $shop['favicon'] }}">
        <link rel="apple-touch-icon" href="{{ $shop['favicon'] }}">
    @elseif (\App\Models\Shop::currentId() === \App\Models\Shop::DEFAULT_ID)
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
        <link rel="manifest" href="/site.webmanifest">
    @else
        {{-- No icon rather than the original shop's /favicon.ico --}}
        <link rel="icon" href="data:,">
    @endif

    {{-- Weights and text size that differ from the defaults (custom-preflight.css, app.css) --}}
    @php($typography = $fonts ? \App\Services\ShopFonts::cssOverrides($fonts) : [])
    @if (! empty($shop['primary_color']) || ! empty($fonts['custom']) || $typography)
        {{-- The shop's accent colour (validated #rrggbb; app.js builds the PrimeVue palette from it)
             and typography (built from ShopFonts only; tailwind.css, custom-preflight.css and app.css read it) --}}
        <style>
            :root {
                @if (! empty($shop['primary_color']))
                --brand-accent: {{ $shop['primary_color'] }};
                --brand-accent-hover: {{ $shop['primary_hover'] }};
                --brand-accent-contrast: {{ $shop['primary_contrast'] }};
                @endif
                @if (! empty($fonts['custom']))
                --shop-font-body: {!! $fonts['body'] !!};
                --shop-font-heading: {!! $fonts['heading'] !!};
                @endif
                @isset($typography['--body-font-weight'])
                --body-font-weight: {{ $typography['--body-font-weight'] }};
                @endisset
                @isset($typography['--heading-font-weight'])
                --heading-font-weight: {{ $typography['--heading-font-weight'] }};
                @endisset
                @isset($typography['--root-font-size'])
                --root-font-size: {{ $typography['--root-font-size'] }};
                @endisset
            }
        </style>
    @endif

    <!-- Scripts -->
    @routes
    @vite(['resources/js/app.js'])
    @inertiaHead
</head>

<body class="font-sans antialiased h-full bg-surface-100 dark:bg-surface-950">
    @inertia
</body>

</html>