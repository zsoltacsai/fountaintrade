<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Preflight\Storage\Exposure;
use App\Preflight\Storage\ObjectStoreProbe;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\TestCase;

final class ObjectStoreProbeTest extends TestCase
{
    public function test_a_working_disk_passes_and_leaves_nothing_behind(): void
    {
        config(['filesystems.disks.files' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/files')]]);
        Storage::fake('files');

        $outcome = $this->app->make(ObjectStoreProbe::class)->run('files');

        $this->assertNull($outcome->failure);
        $this->assertSame(Exposure::NotApplicable, $outcome->exposure);
        $this->assertSame([], Storage::disk('files')->allFiles());
    }

    public function test_an_unknown_disk_fails(): void
    {
        $this->assertNotNull($this->app->make(ObjectStoreProbe::class)->run('missing')->failure);
    }

    public function test_a_disk_that_returns_different_content_fails(): void
    {
        Storage::extend('lossy', function ($app, array $config): FilesystemAdapter {
            $adapter = new class($config['root']) extends LocalFilesystemAdapter
            {
                public function write(string $path, string $contents, Config $config): void
                {
                    parent::write($path, substr($contents, 1), $config);
                }
            };

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
        config(['filesystems.disks.lossy' => ['driver' => 'lossy', 'root' => storage_path('framework/testing/disks/lossy')]]);
        Storage::fake('lossy');

        $outcome = $this->app->make(ObjectStoreProbe::class)->run('lossy');

        $this->assertStringContainsString('differs', (string) $outcome->failure);
        $this->assertSame([], Storage::build(config('filesystems.disks.lossy'))->allFiles());
    }

    public function test_a_disk_that_cannot_write_reports_the_exception_class_only(): void
    {
        Storage::extend('readonly', function ($app, array $config): FilesystemAdapter {
            $adapter = new class($config['root']) extends LocalFilesystemAdapter
            {
                public function write(string $path, string $contents, Config $config): void
                {
                    throw new \RuntimeException('secret-endpoint.example.org refused the key');
                }
            };

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
        config(['filesystems.disks.readonly' => ['driver' => 'readonly', 'root' => storage_path('framework/testing/disks/readonly')]]);

        $failure = (string) $this->app->make(ObjectStoreProbe::class)->run('readonly')->failure;

        $this->assertStringContainsString('RuntimeException', $failure);
        $this->assertStringNotContainsString('secret-endpoint', $failure);
    }
}
