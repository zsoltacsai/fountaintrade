<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use RuntimeException;

final readonly class PermissionMatrix
{
    public const string ALLOWED = '✓';

    public const string DENIED = '–';

    /**
     * @param  array<string, array<string, bool>>  $cells
     */
    private function __construct(public array $cells) {}

    public static function path(): string
    {
        return dirname(__DIR__, 4).'/docs/permissions.md';
    }

    public static function fromDocument(?string $path = null): self
    {
        $path ??= self::path();
        $lines = file($path, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new RuntimeException("Cannot read the permission matrix [{$path}].");
        }

        $cells = [];
        $roles = null;

        foreach ($lines as $line) {
            if (! str_starts_with($line, '|')) {
                $roles = null;

                continue;
            }

            $columns = array_map('trim', explode('|', trim($line, '|')));

            if ($columns[0] === 'Jogosultság') {
                $roles = array_map(static function (string $header): ?string {
                    return preg_match('/\(([a-z-]+)\)$/', $header, $match) === 1 ? $match[1] : null;
                }, $columns);

                continue;
            }

            if ($roles === null || preg_match('/^`([a-z0-9.-]+)`$/', $columns[0], $match) !== 1) {
                continue;
            }

            $permission = $match[1];

            if (isset($cells[$permission])) {
                throw new RuntimeException("Permission [{$permission}] appears twice in the matrix.");
            }

            foreach ($roles as $index => $role) {
                if ($role === null) {
                    continue;
                }

                $cells[$permission][$role] = match ($columns[$index] ?? null) {
                    self::ALLOWED => true,
                    self::DENIED => false,
                    default => throw new RuntimeException("Invalid matrix cell [{$permission}][{$role}]."),
                };
            }
        }

        ksort($cells);

        return new self($cells);
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return array_keys($this->cells);
    }

    /**
     * @return list<string>
     */
    public function grantedTo(string $role): array
    {
        return array_keys(array_filter($this->cells, static fn (array $roles): bool => $roles[$role] ?? false));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public function each(): iterable
    {
        foreach ($this->cells as $permission => $roles) {
            foreach ($roles as $role => $allowed) {
                yield "{$permission} × {$role}" => [$permission, $role, $allowed];
            }
        }
    }
}
