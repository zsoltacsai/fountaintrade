<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $status }} | {{ config('app.name') }}</title>
        <style>
            body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: system-ui, sans-serif; background: #f8fafc; color: #1e293b; }
            main { max-width: 32rem; padding: 2rem; text-align: center; }
            code { font-size: 0.875rem; padding: 0.125rem 0.375rem; border-radius: 0.25rem; background: #e2e8f0; }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ $status }}</h1>
            <p>{{ $message }}</p>
            <p>{{ __('errors.reference') }} <code>{{ $reference }}</code></p>
        </main>
    </body>
</html>
