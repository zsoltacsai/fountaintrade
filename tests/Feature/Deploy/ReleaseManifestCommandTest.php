<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReleaseManifestCommandTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/release-manifest-'.Str::random(8).'.json');
        File::ensureDirectoryExists(dirname($this->path));
        File::put($this->path, '{"releases": ["2.0.0"]}');
        config(['deploy.release_manifest' => $this->path]);
    }

    protected function tearDown(): void
    {
        File::delete($this->path);

        parent::tearDown();
    }

    public function test_a_release_is_appended_and_a_tag_is_accepted(): void
    {
        $this->artisan('ft:release:manifest', ['version' => 'v2.1.0'])->assertSuccessful();
        $this->artisan('ft:release:manifest', ['version' => '2.1.0'])->assertSuccessful();

        $this->assertSame(['releases' => ['2.0.0', '2.1.0']], json_decode(File::get($this->path), true));
        $this->artisan('ft:release:manifest', ['version' => 'v2.1.0', '--check' => true])->assertSuccessful();
    }

    public function test_the_check_fails_for_a_missing_release(): void
    {
        $this->artisan('ft:release:manifest', ['version' => 'v2.1.0', '--check' => true])
            ->expectsOutputToContain('is not in the release manifest')
            ->assertFailed();

        $this->assertSame(['releases' => ['2.0.0']], json_decode(File::get($this->path), true));
    }

    public function test_an_older_or_invalid_release_is_refused(): void
    {
        $this->artisan('ft:release:manifest', ['version' => '1.9.0'])->assertFailed();
        $this->artisan('ft:release:manifest', ['version' => 'next'])->assertExitCode(2);

        $this->assertSame(['releases' => ['2.0.0']], json_decode(File::get($this->path), true));
    }
}
