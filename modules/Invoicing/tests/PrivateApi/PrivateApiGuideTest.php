<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\PrivateApi\Http\Middleware\RequirePrivateApiScope;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class PrivateApiGuideTest extends TestCase
{
    private const string GUIDE = 'docs/internal/private-invoicing-api-integration.md';

    private const string SKILL = '.ai/skills/ft-private-invoicing-api/SKILL.md';

    public function test_the_guide_endpoints_match_the_registered_routes_in_both_directions(): void
    {
        $documented = $this->machine()['endpoints'];
        $registered = [];

        foreach ($this->privateRoutes() as $route) {
            $registered[] = $this->routeLine($route);
        }

        sort($documented);
        sort($registered);

        $this->assertSame($registered, $documented, 'The guide endpoint list differs from the routes.');
    }

    public function test_the_guide_scopes_modes_and_version_match_the_code(): void
    {
        $machine = $this->machine();
        $scopes = PrivateApiScope::values();
        $modes = PrivateApiMode::values();
        sort($scopes);
        sort($modes);
        $documentedScopes = $machine['scopes'];
        $documentedModes = $machine['modes'];
        sort($documentedScopes);
        sort($documentedModes);

        $this->assertSame($scopes, $documentedScopes);
        $this->assertSame($modes, $documentedModes);
        $this->assertSame((string) config('invoicing.private_api.version'), $machine['version']);
        $this->assertStringEndsWith('/'.$machine['version'], trim((string) config('invoicing.private_api.prefix'), '/'));
    }

    public function test_the_guide_error_codes_match_the_codes_the_api_can_return(): void
    {
        $documented = $this->machine()['errors'];
        sort($documented);

        $this->assertSame($this->emittedErrorCodes(), $documented, 'The guide error list differs from the codes in the source.');
    }

    public function test_the_guide_covers_every_section_and_holds_no_real_looking_token(): void
    {
        $guide = $this->read(self::GUIDE);

        foreach (range(1, 16) as $number) {
            $this->assertMatchesRegularExpression('/^## '.$number.'\. /m', $guide, "Section {$number} is missing.");
        }

        $this->assertStringContainsString('vdl_EXAMPLEKEY00.EXAMPLE_NOT_A_REAL_SECRET', $guide);
        $this->assertDoesNotMatchRegularExpression('/vdl_[a-f0-9]{12}\.[A-Za-z0-9_-]{43}/', $guide);
        $this->assertDoesNotMatchRegularExpression('/vdl_[a-f0-9]{12}\.[A-Za-z0-9_-]{43}/', $this->read(self::SKILL));
    }

    public function test_the_skill_points_at_the_guide_and_the_guide_is_listed_once(): void
    {
        $skill = $this->read(self::SKILL);

        $this->assertStringContainsString('docs/internal/private-invoicing-api-integration.md', $skill);
        $this->assertStringContainsString('name: ft-private-invoicing-api', $skill);
        $this->assertStringContainsString('ft-private-invoicing-api', $this->read('docs/project-skills.md'));
        $this->assertStringContainsString('"ft-private-invoicing-api"', $this->read('boost.json'));
    }

    public function test_the_guide_and_the_skill_are_not_referenced_from_public_surfaces(): void
    {
        $needles = ['private-invoicing-api-integration', 'ft-private-invoicing-api'];

        foreach (['lang', 'resources', 'public', 'routes', 'app', 'config'] as $root) {
            $directory = base_path($root);

            if (! is_dir($directory)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());

                if (! $file->isFile() || str_contains($path, '/public/build/') || str_contains($path, '/resources/js/actions/') || str_contains($path, '/resources/js/routes/')) {
                    continue;
                }

                $contents = (string) file_get_contents($path);

                foreach ($needles as $needle) {
                    $this->assertStringNotContainsString($needle, $contents, "{$path} references {$needle}");
                }
            }
        }

        $this->assertFileDoesNotExist(public_path('docs'));
    }

    /**
     * @return list<RoutingRoute>
     */
    private function privateRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'private-api.') && $name !== 'private-api.fallback') {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function routeLine(RoutingRoute $route): string
    {
        $prefix = trim((string) config('invoicing.private_api.prefix'), '/');
        $path = '/'.ltrim(substr($route->uri(), strlen($prefix)), '/');
        $path = (string) preg_replace('/\{[a-z_]+\}/', '{id}', $path);
        $scope = '-';

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, RequirePrivateApiScope::class.':')) {
                $scope = substr($middleware, strlen(RequirePrivateApiScope::class) + 1);
            }
        }

        return $route->methods()[0].' '.$path.' '.$scope;
    }

    /**
     * @return list<string>
     */
    private function emittedErrorCodes(): array
    {
        $codes = [];
        $directory = base_path('modules/Invoicing/src/PrivateApi');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            $patterns = [
                '/ApiOutcome::error\(\s*\d+,\s*\'([a-z_]+)\'/',
                '/PrivateApiResponder::error\(\s*\$request,\s*\d+,\s*\'([a-z_]+)\'/',
                '/new InvoiceInputInvalid\(\s*\'([a-z_]+)\'/',
            ];

            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $contents, $matches);
                $codes = [...$codes, ...$matches[1]];
            }
        }

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * @return array{version: string, endpoints: list<string>, scopes: list<string>, modes: list<string>, errors: list<string>}
     */
    private function machine(): array
    {
        $found = preg_match('/```machine\R(.*?)\R```/s', $this->read(self::GUIDE), $block);

        $this->assertSame(1, $found, 'The machine block is missing.');
        $this->assertArrayHasKey(1, $block);

        $machine = ['version' => '', 'endpoints' => [], 'scopes' => [], 'modes' => [], 'errors' => []];

        foreach (preg_split('/\R/', trim($block[1])) ?: [] as $line) {
            if (str_starts_with($line, 'version: ')) {
                $machine['version'] = trim(substr($line, 9));
            } elseif (str_starts_with($line, 'scopes: ')) {
                $machine['scopes'] = array_values(array_filter(explode(' ', substr($line, 8))));
            } elseif (str_starts_with($line, 'modes: ')) {
                $machine['modes'] = array_values(array_filter(explode(' ', substr($line, 7))));
            } elseif (str_starts_with($line, 'errors: ')) {
                $machine['errors'] = array_values(array_filter(explode(' ', substr($line, 8))));
            } elseif (preg_match('/^(GET|POST|PUT|PATCH|DELETE) \/\S* \S+$/', $line) === 1) {
                $machine['endpoints'][] = $line;
            }
        }

        return $machine;
    }

    private function read(string $path): string
    {
        $file = base_path($path);
        $this->assertFileExists($file);

        return (string) file_get_contents($file);
    }
}
