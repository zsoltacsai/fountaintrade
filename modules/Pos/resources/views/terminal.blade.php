<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#111827">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <title>{{ __('pos::terminal.app_name') }}</title>
        <link rel="manifest" href="{{ route('pos.terminal.manifest', [], false) }}">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/pos-terminal/icon-192.png">
        @vite(['resources/js/pos-terminal/main.ts'])
    </head>
    <body class="bg-background text-foreground font-sans antialiased">
        <div id="pos-terminal"></div>
        <noscript>{{ __('pos::terminal.requires_javascript') }}</noscript>
    </body>
</html>
