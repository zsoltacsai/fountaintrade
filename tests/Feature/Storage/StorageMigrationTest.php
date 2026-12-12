<?php

declare(strict_types=1);

namespace Tests\Feature\Storage;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;
use Tests\TestCase;

final class StorageMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['source', 'target'] as $disk) {
            config(["filesystems.disks.{$disk}" => ['driver' => 'local', 'root' => storage_path("framework/testing/disks/{$disk}")]]);
            Storage::fake($disk);
        }

        Storage::disk('source')->put('tenants/1/invoices/10/aaa.pdf', '%PDF-1.7 first');
        Storage::disk('source')->put('tenants/1/imports/5/source.csv', "name;email\nAnna;a@example.org\n");
        Storage::disk('source')->put('tenants/2/catalog/products/3/thumb.webp', str_repeat('x', 3000));
    }

    public function test_the_default_run_is_a_dry_run_and_writes_nothing(): void
    {
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target'])
            ->expectsOutputToContain('Dry run')
            ->expectsOutputToContain('files: 3, would copy: 3, identical: 0, conflict: 0, failed: 0')
            ->assertSuccessful();

        $this->assertSame([], Storage::disk('target')->allFiles());
    }

    public function test_execute_copies_every_file_with_the_same_key_and_keeps_the_source(): void
    {
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])
            ->expectsOutputToContain('copied: 3')
            ->assertSuccessful();

        foreach (Storage::disk('source')->allFiles() as $path) {
            $this->assertSame(hash('sha256', (string) Storage::disk('source')->get($path)), hash('sha256', (string) Storage::disk('target')->get($path)), $path);
        }

        $this->assertCount(3, Storage::disk('target')->allFiles());
        $this->assertCount(3, Storage::disk('source')->allFiles());
    }

    public function test_a_second_run_finds_everything_identical_and_a_deleted_file_is_copied_again(): void
    {
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])->assertSuccessful();

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])
            ->expectsOutputToContain('copied: 0, identical: 3')
            ->assertSuccessful();

        Storage::disk('target')->delete('tenants/1/imports/5/source.csv');

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])
            ->expectsOutputToContain('copied: 1, identical: 2')
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('target')->exists('tenants/1/imports/5/source.csv'));
    }

    public function test_a_different_object_at_the_target_is_reported_and_never_overwritten(): void
    {
        Storage::disk('target')->put('tenants/1/invoices/10/aaa.pdf', '%PDF-1.7 other');
        Storage::disk('target')->put('tenants/1/imports/5/source.csv', 'short');

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])
            ->expectsOutputToContain('conflict: 2')
            ->assertFailed();

        $this->assertSame('%PDF-1.7 other', Storage::disk('target')->get('tenants/1/invoices/10/aaa.pdf'));
        $this->assertSame('short', Storage::disk('target')->get('tenants/1/imports/5/source.csv'));
        $this->assertTrue(Storage::disk('target')->exists('tenants/2/catalog/products/3/thumb.webp'));
    }

    public function test_the_prefix_limits_the_files(): void
    {
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true, '--prefix' => 'tenants/1'])
            ->expectsOutputToContain('copied: 2')
            ->assertSuccessful();

        $this->assertFalse(Storage::disk('target')->exists('tenants/2/catalog/products/3/thumb.webp'));
    }

    public function test_a_copy_that_does_not_match_the_source_checksum_is_removed_and_fails(): void
    {
        Storage::extend('corrupting', function ($app, array $config): FilesystemAdapter {
            $adapter = new class($config['root']) extends LocalFilesystemAdapter
            {
                public function writeStream(string $path, $contents, Config $config): void
                {
                    $this->write($path, (string) stream_get_contents($contents).'!', $config);
                }
            };

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
        config(['filesystems.disks.damaged' => ['driver' => 'corrupting', 'root' => storage_path('framework/testing/disks/damaged')]]);
        Storage::fake('damaged');

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'damaged', '--execute' => true])
            ->expectsOutputToContain('failed: 3')
            ->assertFailed();

        $this->assertSame([], Storage::build(config('filesystems.disks.damaged'))->allFiles());
    }

    public function test_a_write_that_fails_midway_leaves_no_partial_object_and_the_next_run_succeeds(): void
    {
        $failures = 0;

        Storage::extend('interrupted', function ($app, array $config) use (&$failures): FilesystemAdapter {
            $adapter = new class($config['root'], $failures) extends LocalFilesystemAdapter
            {
                public function __construct(string $root, private int &$failures)
                {
                    parent::__construct($root);
                }

                public function writeStream(string $path, $contents, Config $config): void
                {
                    if ($this->failures > 0) {
                        $this->failures--;
                        $this->write($path, 'partial', $config);

                        throw new RuntimeException('connection lost');
                    }

                    parent::writeStream($path, $contents, $config);
                }
            };

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
        config(['filesystems.disks.flaky' => ['driver' => 'interrupted', 'root' => storage_path('framework/testing/disks/flaky')]]);
        Storage::fake('flaky');
        $failures = 1;

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'flaky', '--execute' => true])
            ->expectsOutputToContain('copied: 2')
            ->expectsOutputToContain('failed: 1')
            ->expectsOutputToContain('the partial target object was removed')
            ->assertFailed();

        $this->assertCount(2, Storage::build(config('filesystems.disks.flaky'))->allFiles());

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'flaky', '--execute' => true])
            ->expectsOutputToContain('copied: 1, identical: 2')
            ->assertSuccessful();

        foreach (Storage::disk('source')->allFiles() as $path) {
            $this->assertSame(hash('sha256', (string) Storage::disk('source')->get($path)), hash('sha256', (string) Storage::build(config('filesystems.disks.flaky'))->get($path)), $path);
        }
    }

    public function test_it_refuses_the_same_disk_the_same_location_and_an_unknown_disk(): void
    {
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'source'])->assertFailed();

        config(['filesystems.disks.alias' => config('filesystems.disks.source')]);
        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'alias'])
            ->expectsOutputToContain('same location')
            ->assertFailed();

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'missing'])
            ->expectsOutputToContain('not configured')
            ->assertFailed();
    }

    public function test_an_enabled_platform_object_lock_blocks_the_copy_unless_it_is_acknowledged(): void
    {
        config(['invoicing.retention.object_lock.enabled' => true]);

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true])
            ->expectsOutputToContain('object lock')
            ->assertFailed();
        $this->assertSame([], Storage::disk('target')->allFiles());

        $this->artisan('ft:storage:migrate', ['from' => 'source', 'to' => 'target', '--execute' => true, '--without-object-lock' => true])
            ->assertSuccessful();
        $this->assertCount(3, Storage::disk('target')->allFiles());
    }
}
