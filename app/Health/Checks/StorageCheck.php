<?php

declare(strict_types=1);

namespace App\Health\Checks;

use App\Health\HealthCheck;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\FilesystemManager;

final readonly class StorageCheck implements HealthCheck
{
    public function __construct(
        private FilesystemManager $filesystem,
        private Repository $config,
    ) {}

    public function name(): string
    {
        return 'storage';
    }

    public function check(): bool
    {
        $diskName = (string) $this->config->get('health.storage_disk');

        /** @var array<string, mixed> $diskConfig */
        $diskConfig = $this->config->get("filesystems.disks.{$diskName}", []);

        $disk = $this->filesystem->build([...$diskConfig, 'throw' => true]);
        $content = bin2hex(random_bytes(8));
        $path = trim((string) $this->config->get('health.storage_probe_directory'), '/').'/'.$content;

        $disk->put($path, $content);
        $readBack = $disk->get($path);
        $disk->delete($path);

        return $readBack === $content;
    }
}
