<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use FountainTrade\Pos\Offline\TerminalAssets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class TerminalShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shell_is_public_and_links_the_manifest(): void
    {
        $this->get('/pos-terminal')
            ->assertOk()
            ->assertSee('id="pos-terminal"', false)
            ->assertSee('/pos-terminal/manifest.webmanifest', false)
            ->assertHeader('Content-Security-Policy');
    }

    public function test_the_manifest_describes_an_installable_standalone_app(): void
    {
        $response = $this->get('/pos-terminal/manifest.webmanifest')->assertOk();

        $this->assertStringContainsString('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $response->assertJsonPath('start_url', '/pos-terminal')
            ->assertJsonPath('scope', '/pos-terminal')
            ->assertJsonPath('display', 'standalone');

        /** @var list<array<string, mixed>> $icons */
        $icons = $response->json('icons');
        $sizes = array_column($icons, 'sizes');
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);

        foreach ($icons as $icon) {
            $this->assertFileExists(public_path(ltrim((string) $icon['src'], '/')));
        }
    }

    public function test_the_service_worker_is_scoped_to_the_terminal_and_precaches_the_shell(): void
    {
        $response = $this->get('/pos-terminal/sw.js')->assertOk();

        $this->assertStringContainsString('javascript', (string) $response->headers->get('Content-Type'));
        $response->assertHeader('Service-Worker-Allowed', '/pos-terminal');
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));

        $body = $response->getContent();
        $this->assertIsString($body);
        $this->assertStringNotContainsString('__VERSION__', $body);
        $this->assertStringNotContainsString('__PRECACHE__', $body);
        $this->assertStringContainsString('"/pos-terminal"', $body);
        $this->assertStringContainsString('"/pos-terminal/manifest.webmanifest"', $body);
        $this->assertStringNotContainsString('/api/', $body);
        $this->assertStringContainsString('manifestResponse', $body);
    }

    public function test_the_precache_list_contains_the_built_entry_with_its_imports_css_and_locale_chunks(): void
    {
        $path = sys_get_temp_dir().'/pos-terminal-manifest-'.bin2hex(random_bytes(4)).'.json';
        File::put($path, (string) json_encode([
            TerminalAssets::ENTRY => [
                'file' => 'assets/terminal-abc.js',
                'css' => ['assets/terminal-abc.css'],
                'imports' => ['_vendor-def.js'],
                'dynamicImports' => ['virtual:ft-i18n-locale/hu'],
            ],
            '_vendor-def.js' => ['file' => 'assets/vendor-def.js', 'imports' => ['_vendor-def.js']],
            'virtual:ft-i18n-locale/hu' => ['file' => 'assets/hu-123.js'],
            'resources/js/app.ts' => ['file' => 'assets/app-999.js'],
        ]));

        try {
            $paths = (new TerminalAssets($path))->paths();
        } finally {
            File::delete($path);
        }

        $this->assertContains('/pos-terminal', $paths);
        $this->assertContains('/build/assets/terminal-abc.js', $paths);
        $this->assertContains('/build/assets/terminal-abc.css', $paths);
        $this->assertContains('/build/assets/vendor-def.js', $paths);
        $this->assertContains('/build/assets/hu-123.js', $paths);
        $this->assertNotContains('/build/assets/app-999.js', $paths);
        $this->assertSame(count($paths), count(array_unique($paths)));
    }

    public function test_a_missing_build_manifest_leaves_only_the_fixed_shell_assets(): void
    {
        $paths = (new TerminalAssets('/nonexistent/manifest.json'))->paths();

        $this->assertSame(['/pos-terminal', '/pos-terminal/manifest.webmanifest', '/pos-terminal/icon-192.png', '/pos-terminal/icon-512.png', '/pos-terminal/icon-maskable-512.png'], $paths);
    }
}
