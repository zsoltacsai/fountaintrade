<?php

declare(strict_types=1);

namespace App\Updates;

use Carbon\CarbonImmutable;
use JsonException;
use Throwable;

final readonly class UpdateStatusReader
{
    private const int MAX_BYTES = 1_048_576;

    public function __construct(
        private string $directory,
        private int $agentStaleAfter,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function current(): ?array
    {
        return $this->read('current.json');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(): array
    {
        $entries = $this->read('history.json')['entries'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, is_array(...))) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function available(): ?array
    {
        return $this->read('available.json');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function notice(): ?array
    {
        return $this->read('notice.json');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function requestResult(string $id): ?array
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{7,63}$/', $id) !== 1) {
            return null;
        }

        return $this->read('requests/'.$id.'.json');
    }

    /**
     * @return array{online: bool, heartbeat_at: string|null}
     */
    public function agent(): array
    {
        $heartbeat = $this->read('agent.json')['heartbeat_at'] ?? null;

        if (! is_string($heartbeat)) {
            return ['online' => false, 'heartbeat_at' => null];
        }

        try {
            $at = CarbonImmutable::parse($heartbeat);
        } catch (Throwable) {
            return ['online' => false, 'heartbeat_at' => null];
        }

        return [
            'online' => $at->greaterThan(CarbonImmutable::now()->subSeconds($this->agentStaleAfter)),
            'heartbeat_at' => $at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $file): ?array
    {
        $path = rtrim($this->directory, '/').'/'.$file;

        if (! is_file($path) || is_link($path) || filesize($path) > self::MAX_BYTES) {
            return null;
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        try {
            $decoded = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) && ($decoded['schema'] ?? null) === 1 ? $decoded : null;
    }
}
