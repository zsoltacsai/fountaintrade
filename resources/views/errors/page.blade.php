<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <base target="_top">
        <title>{{ $title }} | {{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <style>
            :root { color-scheme: light dark; --surface: #f8fafc; --card: #ffffff; --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --accent: #2563eb; --accent-hover: #1d4ed8; --tint: #e2e8f0; }
            @media (prefers-color-scheme: dark) { :root { --surface: #0b1120; --card: #111827; --ink: #f1f5f9; --muted: #94a3b8; --line: #1f2937; --accent: #3b82f6; --accent-hover: #60a5fa; --tint: #1f2937; } }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.5rem; padding: 1.5rem 1rem; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: var(--surface); color: var(--ink); line-height: 1.5; }
            .brand { display: flex; align-items: center; gap: 0.625rem; color: inherit; text-decoration: none; font-size: 1.25rem; font-weight: 600; letter-spacing: -0.01em; }
            .brand svg { height: 1.75rem; width: auto; }
            main { width: 100%; max-width: 32rem; padding: 2rem 1.5rem; text-align: center; background: var(--card); border: 1px solid var(--line); border-radius: 1rem; }
            .status { margin: 0; font-size: 3.5rem; font-weight: 700; line-height: 1; letter-spacing: -0.03em; color: var(--accent); }
            h1 { margin: 0.75rem 0 0; font-size: 1.5rem; line-height: 1.25; }
            p { margin: 0.75rem 0 0; color: var(--muted); overflow-wrap: anywhere; }
            p.retry { color: var(--ink); font-weight: 600; }
            code { font-size: 0.875rem; padding: 0.125rem 0.375rem; border-radius: 0.25rem; background: var(--tint); color: var(--ink); overflow-wrap: anywhere; }
            .actions { margin-top: 1.5rem; display: flex; flex-wrap: wrap; justify-content: center; gap: 0.75rem; }
            .button { display: inline-block; padding: 0.625rem 1.25rem; border-radius: 0.5rem; border: 1px solid var(--accent); background: var(--accent); color: #ffffff; font-weight: 600; text-decoration: none; }
            .button:hover { background: var(--accent-hover); border-color: var(--accent-hover); }
            .button.secondary { background: transparent; color: var(--accent); }
            .button.secondary:hover { background: var(--tint); }
            @media (max-width: 480px) { main { padding: 1.5rem 1rem; } .status { font-size: 3rem; } .actions { flex-direction: column; } .button { width: 100%; } }
        </style>
    </head>
    <body>
        <a class="brand" href="/">
            <svg viewBox="0 0 96.9 71" aria-hidden="true">
                <defs>
                    <clipPath id="vendolum-clip">
                        <path d="M12.1 2.5 L9.9 2.9 L6.4 4.4 L3.1 7.2 L1.7 9.2 L0.6 11.7 L0 14.9 L0.1 17.4 L1 20.6 L28 65.4 L30.2 67.7 L33.9 69.9 L36.2 70.6 L39.9 70.9 L59.2 70.7 L63.9 69 L67.1 66.5 L69.1 63.9 L95 21.9 L96.6 17.3 L96.7 13.3 L95.8 9.7 L94.4 7 L92 4.2 L89.2 2.2 L85.4 0.6 L81.6 0 L78.1 0.2 L74.8 1.1 L70.7 3.4 L67.5 6.6 L54.3 27.9 L53.4 28.6 L40.8 7.5 L36.7 4.1 L34 3 L31.5 2.5 Z" />
                    </clipPath>
                    <linearGradient id="vendolum-left" x1="6" y1="6" x2="37" y2="50.9" gradientUnits="userSpaceOnUse">
                        <stop offset="0" stop-color="#0067FB" />
                        <stop offset="1" stop-color="#0119D1" />
                    </linearGradient>
                    <linearGradient id="vendolum-right" x1="92.2" y1="8" x2="38.1" y2="66.9" gradientUnits="userSpaceOnUse">
                        <stop offset="0" stop-color="#4CF5AC" />
                        <stop offset="0.52" stop-color="#23D4EA" />
                        <stop offset="1" stop-color="#015FFB" />
                    </linearGradient>
                </defs>
                <g clip-path="url(#vendolum-clip)">
                    <rect width="96.9" height="71" fill="url(#vendolum-left)" />
                    <polygon points="74.5 -5 101.9 -5 101.9 75.9 24.6 75.9" fill="url(#vendolum-right)" />
                </g>
            </svg>
            <span>{{ config('app.name') }}</span>
        </a>
        <main>
            <p class="status">{{ $status }}</p>
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
            @isset($retry)
                <p class="retry">{{ $retry }}</p>
            @endisset
            @isset($reference)
                <p>{{ __('errors.reference') }} <code>{{ $reference }}</code></p>
            @endisset
            @isset($support)
                <p>{{ __('errors.support.contact') }} <a href="{{ $support['link'] }}">{{ $support['address'] }}</a></p>
            @endisset
            @if (! empty($actions))
                <div class="actions">
                    @foreach ($actions as $action)
                        <a class="button{{ $loop->first ? '' : ' secondary' }}" href="{{ $action['url'] }}">{{ $action['label'] }}</a>
                    @endforeach
                </div>
            @endif
        </main>
    </body>
</html>
