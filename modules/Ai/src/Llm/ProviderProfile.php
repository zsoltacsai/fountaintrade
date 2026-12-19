<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use SensitiveParameter;

final readonly class ProviderProfile
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $name,
        public string $driver,
        #[SensitiveParameter] private array $options = [],
    ) {}

    public function string(string $key): ?string
    {
        $value = $this->options[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function integer(string $key, int $default, int $min, int $max): int
    {
        $value = $this->options[$key] ?? null;

        return is_int($value) ? max($min, min($max, $value)) : $default;
    }

    public function flag(string $key, bool $default = false): bool
    {
        $value = $this->options[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }

    public function __debugInfo(): array
    {
        return ['name' => $this->name, 'driver' => $this->driver];
    }
}
