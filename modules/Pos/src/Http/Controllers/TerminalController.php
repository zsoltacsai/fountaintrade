<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Pos\Offline\TerminalAssets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final readonly class TerminalController
{
    public function __construct(private TerminalAssets $assets) {}

    public function shell(): View
    {
        return view('pos::terminal');
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => '/pos-terminal',
            'name' => __('pos::terminal.app_name'),
            'short_name' => __('pos::terminal.short_name'),
            'start_url' => '/pos-terminal',
            'scope' => '/pos-terminal',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#111827',
            'theme_color' => '#111827',
            'icons' => [
                ['src' => '/pos-terminal/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pos-terminal/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pos-terminal/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'])->header('Cache-Control', 'no-cache');
    }

    public function serviceWorker(): Response
    {
        return response($this->assets->serviceWorker(), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, max-age=0',
            'Service-Worker-Allowed' => '/pos-terminal',
        ]);
    }
}
