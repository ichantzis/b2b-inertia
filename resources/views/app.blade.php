<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1">

    <title inertia>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">

    @php($shop = $page['props']['shop'] ?? [])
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

    @if (! empty($shop['primary_color']))
        {{-- The shop's accent colour (validated #rrggbb); app.js builds the PrimeVue palette from it --}}
        <style>
            :root {
                --brand-accent: {{ $shop['primary_color'] }};
                --brand-accent-hover: {{ $shop['primary_hover'] }};
                --brand-accent-contrast: {{ $shop['primary_contrast'] }};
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