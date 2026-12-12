<?php

declare(strict_types=1);

namespace App\Storage;

use Closure;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final readonly class StorageMigrator
{
    public function __construct(private FilesystemManager $filesystems) {}

    /**
     * @param  Closure(string, MigrationOutcome, string): void|null  $progress
     */
    public function migrate(string $from, string $to, string $prefix, bool $execute, ?Closure $progress = null): MigrationReport
    {
        $this->assertDistinct($from, $to);

        $source = $this->disk($from);
        $target = $this->disk($to);
        $report = new MigrationReport;

        foreach ($this->paths($source, $prefix) as $path) {
            [$outcome, $bytes, $detail] = $this->transfer($source, $target, $path, $execute);

            $report->record($outcome, $bytes);

            if ($progress !== null) {
                $progress($path, $outcome, $detail);
            }
        }

        return $report;
    }

    /**
     * @return array{0: MigrationOutcome, 1: int, 2: string}
     */
    private function transfer(FilesystemAdapter $source, FilesystemAdapter $target, string $path, bool $execute): array
    {
        try {
            $size = $source->size($path);

            if ($target->exists($path)) {
                return $this->compare($source, $target, $path, $size);
            }

            if (! $execute) {
                return [MigrationOutcome::WouldCopy, $size, ''];
            }

            return $this->copy($source, $target, $path, $size);
        } catch (Throwable $exception) {
            return [MigrationOutcome::Failed, 0, $exception::class];
        }
    }

    /**
     * @return array{0: MigrationOutcome, 1: int, 2: string}
     */
    private function compare(FilesystemAdapter $source, FilesystemAdapter $target, string $path, int $size): array
    {
        if ($target->size($path) !== $size) {
            return [MigrationOutcome::Conflict, 0, 'the target object has a different size'];
        }

        return $this->digest($source, $path) === $this->digest($target, $path)
            ? [MigrationOutcome::Identical, 0, '']
            : [MigrationOutcome::Conflict, 0, 'the target object has different content'];
    }

    /**
     * @return array{0: MigrationOutcome, 1: int, 2: string}
     */
    private function copy(FilesystemAdapter $source, FilesystemAdapter $target, string $path, int $size): array
    {
        $buffer = fopen('php://temp/maxmemory:8388608', 'w+b');
        $stream = $source->readStream($path);

        if ($buffer === false || ! is_resource($stream)) {
            return [MigrationOutcome::Failed, 0, 'the source object could not be read'];
        }

        try {
            $expected = $this->buffer($stream, $buffer);
        } finally {
            fclose($stream);
        }

        try {
            if ($expected === null) {
                return [MigrationOutcome::Failed, 0, 'the source object could not be read'];
            }

            $target->writeStream($path, $buffer, ['visibility' => 'private']);
            $matches = $this->digest($target, $path) === $expected;
        } catch (Throwable $exception) {
            return [MigrationOutcome::Failed, 0, $this->removePartial($target, $path, $exception::class.' while writing the target object')];
        } finally {
            fclose($buffer);
        }

        if (! $matches) {
            return [MigrationOutcome::Failed, 0, $this->removePartial($target, $path, 'the copy did not match the source checksum')];
        }

        return [MigrationOutcome::Copied, $size, $expected];
    }

    /**
     * @param  resource  $stream
     * @param  resource  $buffer
     */
    private function buffer($stream, $buffer): ?string
    {
        $hash = hash_init('sha256');

        while (! feof($stream)) {
            $chunk = fread($stream, 1048576);

            if ($chunk === false) {
                return null;
            }

            hash_update($hash, $chunk);
            fwrite($buffer, $chunk);
        }

        rewind($buffer);

        return hash_final($hash);
    }

    private function removePartial(FilesystemAdapter $target, string $path, string $reason): string
    {
        try {
            $target->delete($path);

            return $reason.'; the partial target object was removed';
        } catch (Throwable) {
            return $reason.'; the partial target object could not be removed, delete it before the next run';
        }
    }

    private function digest(FilesystemAdapter $disk, string $path): string
    {
        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException('The object could not be read.');
        }

        try {
            $hash = hash_init('sha256');

            while (! feof($stream)) {
                $chunk = fread($stream, 1048576);

                if ($chunk === false) {
                    throw new RuntimeException('The object could not be read.');
                }

                hash_update($hash, $chunk);
            }

            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return iterable<string>
     */
    private function paths(FilesystemAdapter $source, string $prefix): iterable
    {
        foreach ($source->getDriver()->listContents(trim($prefix, '/'), true) as $attributes) {
            if ($attributes->isFile()) {
                yield $attributes->path();
            }
        }
    }

    private function disk(string $name): FilesystemAdapter
    {
        /** @var array<string, mixed>|null $config */
        $config = config("filesystems.disks.{$name}");

        if (! is_array($config)) {
            throw new InvalidArgumentException("The disk {$name} is not configured.");
        }

        $disk = $this->filesystems->build([...$config, 'throw' => true]);

        if (! $disk instanceof FilesystemAdapter) {
            throw new InvalidArgumentException("The disk {$name} cannot be used.");
        }

        return $disk;
    }

    private function assertDistinct(string $from, string $to): void
    {
        if ($from === $to) {
            throw new InvalidArgumentException('The source and the target disk must differ.');
        }

        $keys = ['driver', 'root', 'bucket', 'endpoint'];
        $left = array_intersect_key((array) config("filesystems.disks.{$from}"), array_flip($keys));
        $right = array_intersect_key((array) config("filesystems.disks.{$to}"), array_flip($keys));

        if ($left === $right) {
            throw new InvalidArgumentException('The source and the target disk point to the same location.');
        }
    }
}
