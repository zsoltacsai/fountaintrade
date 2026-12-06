<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class PrivateApiHygieneTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    private const string FLAG = 'invoicing.private-api';

    public function test_the_flag_is_declared_hidden_in_the_manifest(): void
    {
        $this->assertContains(self::FLAG, $this->app->make(ModuleManager::class)->hiddenFeatures());
    }

    public function test_the_enabled_hidden_flag_is_not_shared_with_the_frontend(): void
    {
        $this->enablePrivateApi();

        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('features', static fn ($features): bool => ! in_array(self::FLAG, (array) $features, true)));
    }

    public function test_the_public_sources_do_not_mention_the_private_api(): void
    {
        $needles = [self::FLAG, 'api/private', 'private-api', 'private_api'];
        $roots = [
            base_path('lang'),
            base_path('resources/views'),
            base_path('resources/js'),
            base_path('public'),
            base_path('modules/Invoicing/lang'),
        ];

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());

                if (! $file->isFile() || preg_match('#/resources/js/(actions|routes|wayfinder)/|/public/build/|/public/hot$#', $path) === 1) {
                    continue;
                }

                if (! in_array($file->getExtension(), ['json', 'php', 'vue', 'ts', 'js', 'html', 'txt', 'xml', 'md'], true)) {
                    continue;
                }

                $contents = (string) file_get_contents($path);

                foreach ($needles as $needle) {
                    $this->assertStringNotContainsString($needle, $contents, "{$path} mentions {$needle}");
                }
            }
        }
    }

    public function test_the_internal_guide_is_not_published_and_holds_no_token(): void
    {
        $guide = base_path('docs/internal/private-invoicing-api-integration.md');

        $this->assertFileExists($guide);
        $this->assertDoesNotMatchRegularExpression('/vdl_[a-f0-9]{12}\.[A-Za-z0-9_-]{43}/', (string) file_get_contents($guide));
        $this->assertFileDoesNotExist(public_path('docs'));
    }

    public function test_the_flag_is_defined_but_off_by_default(): void
    {
        $this->assertTrue($this->app->make(FeatureFlags::class)->defined(self::FLAG));
        $this->getJson(self::API.'/self')->assertNotFound();
    }
}
