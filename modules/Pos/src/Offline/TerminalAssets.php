<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;

final readonly class TerminalAssets
{
    public function __construct(private ?string $manifestPath = null) {}

    public const string ENTRY = 'resources/js/pos-terminal/main.ts';

    private const array FIXED = [
        '/pos-terminal',
        '/pos-terminal/manifest.webmanifest',
        '/pos-terminal/icon-192.png',
        '/pos-terminal/icon-512.png',
        '/pos-terminal/icon-maskable-512.png',
    ];

    public function serviceWorker(): string
    {
        $paths = $this->paths();
        $source = File::get(dirname(__DIR__, 2).'/resources/terminal/sw.js');

        return str_replace(
            ['__VERSION__', '__PRECACHE__'],
            [substr(hash('sha256', (string) json_encode($paths)), 0, 16), (string) json_encode($paths, JSON_UNESCAPED_SLASHES)],
            $source,
        );
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_values(array_unique([...self::FIXED, ...$this->built()]));
    }

    /**
     * @return list<string>
     */
    private function built(): array
    {
        if (Vite::isRunningHot()) {
            return [];
        }

        $manifestPath = $this->manifestPath ?? public_path('build/manifest.json');

        if (! File::exists($manifestPath)) {
            return [];
        }

        $manifest = json_decode(File::get($manifestPath), true);

        if (! is_array($manifest) || ! isset($manifest[self::ENTRY]) || ! is_array($manifest[self::ENTRY])) {
            return [];
        }

        $files = [];
        $seen = [];
        $this->collect($manifest, self::ENTRY, $files, $seen);

        return array_map(static fn (string $file): string => '/build/'.$file, array_keys($files));
    }

    /**
     * @param  array<mixed>  $manifest
     * @param  array<string, true>  $files
     * @param  array<string, true>  $seen
     */
    private function collect(array $manifest, string $key, array &$files, array &$seen): void
    {
        $chunk = $manifest[$key] ?? null;

        if (! is_array($chunk) || isset($seen[$key])) {
            return;
        }

        $seen[$key] = true;

        foreach ([$chunk['file'] ?? null, ...(array) ($chunk['css'] ?? [])] as $file) {
            if (is_string($file) && $file !== '') {
                $files[$file] = true;
            }
        }

        foreach ([...(array) ($chunk['imports'] ?? []), ...(array) ($chunk['dynamicImports'] ?? [])] as $import) {
            if (is_string($import)) {
                $this->collect($manifest, $import, $files, $seen);
            }
        }
    }
}
