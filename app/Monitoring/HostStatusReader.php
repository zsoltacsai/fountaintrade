<?php

declare(strict_types=1);

namespace App\Monitoring;

use Carbon\CarbonImmutable;
use JsonException;
use Throwable;

final readonly class HostStatusReader
{
    private const array STATUSES = ['ok', 'warn', 'crit', 'unknown'];

    private const int MAX_BYTES = 65536;

    public function __construct(private string $directory, private int $staleFactor = 3) {}

    /**
     * @return array{available: bool, overall: string|null, updated_at: string|null, stale: bool, checks: array<string, array{status: string, message: string}>}
     */
    public function read(): array
    {
        $unavailable = ['available' => false, 'overall' => null, 'updated_at' => null, 'stale' => false, 'checks' => []];
        $file = rtrim($this->directory, '/').'/monitor.json';

        $contents = $this->contents($file);

        if ($contents === null) {
            return $unavailable;
        }

        try {
            $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $unavailable;
        }

        if (! is_array($data) || ($data['schema'] ?? null) !== 1 || ! is_string($data['updated_at'] ?? null) || ! is_array($data['checks'] ?? null)) {
            return $unavailable;
        }

        $checks = [];

        foreach ($data['checks'] as $name => $check) {
            if (! is_string($name) || ! is_array($check) || ! in_array($check['status'] ?? null, self::STATUSES, true)) {
                continue;
            }

            $checks[$name] = ['status' => $check['status'], 'message' => mb_substr((string) ($check['message'] ?? ''), 0, 300)];
        }

        $interval = is_int($data['interval_seconds'] ?? null) && $data['interval_seconds'] > 0 ? $data['interval_seconds'] : 60;

        return [
            'available' => true,
            'overall' => in_array($data['overall'] ?? null, self::STATUSES, true) ? $data['overall'] : null,
            'updated_at' => $data['updated_at'],
            'stale' => $this->isStale($data['updated_at'], $interval),
            'checks' => $checks,
        ];
    }

    private function contents(string $file): ?string
    {
        if (is_link($file) || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $directory = realpath($this->directory);
        $real = realpath($file);

        if ($directory === false || $real === false || ! str_starts_with($real, $directory.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $size = filesize($real);

        if ($size === false || $size > self::MAX_BYTES) {
            return null;
        }

        $contents = file_get_contents($real, false, null, 0, self::MAX_BYTES + 1);

        return $contents === false || strlen($contents) > self::MAX_BYTES ? null : $contents;
    }

    private function isStale(string $updatedAt, int $interval): bool
    {
        try {
            return CarbonImmutable::parse($updatedAt)->addSeconds($interval * $this->staleFactor)->isPast();
        } catch (Throwable) {
            return true;
        }
    }
}
