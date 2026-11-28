<?php

declare(strict_types=1);

namespace App\Deploy;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Filesystem\Filesystem;

final readonly class DestructiveMigrationGuard
{
    public const string UNANALYSABLE = '(the migration is not an anonymous Migration class and cannot be analysed)';

    /** @var list<string> */
    public const array DESTRUCTIVE_PATTERNS = [
        '/^\s*drop\s+(table|database|schema|view)\b/i',
        '/^\s*truncate\b/i',
        '/^\s*rename\s+table\b/i',
        '/^\s*alter\s+table\s+.+?\brename\s+(to|as|column)\b/is',
        '/^\s*alter\s+table\s+.+?\bdrop\s+(?!(index|key|unique|foreign|primary|constraint|check)\b)/is',
        '/^\s*alter\s+table\s+.+?\bchange\s+/is',
    ];

    public function __construct(
        private PendingMigrations $pending,
        private DatabaseManager $database,
        private Filesystem $files,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public function violations(): array
    {
        $violations = [];

        foreach ($this->pending->files() as $name => $path) {
            $statements = array_values(array_filter(
                $this->statementsOf($path),
                static fn (string $statement): bool => $statement === self::UNANALYSABLE || self::isDestructive($statement),
            ));

            if ($statements !== []) {
                $violations[$name] = $statements;
            }
        }

        return $violations;
    }

    public static function isDestructive(string $statement): bool
    {
        foreach (self::DESTRUCTIVE_PATTERNS as $pattern) {
            if (preg_match($pattern, $statement) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function statementsOf(string $path): array
    {
        $migration = $this->files->getRequire($path);

        if (! $migration instanceof Migration || ! method_exists($migration, 'up')) {
            return [self::UNANALYSABLE];
        }

        $connectionName = $migration->getConnection() ?? $this->database->getDefaultConnection();
        $connection = $this->database->connection($connectionName);

        $queries = $this->database->usingConnection(
            $connectionName,
            fn (): array => $connection->pretend(static function () use ($migration): void {
                $migration->up();
            }),
        );

        return array_values(array_map(static fn (array $query): string => (string) $query['query'], $queries));
    }
}
