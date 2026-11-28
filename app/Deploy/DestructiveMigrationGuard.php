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
        '/^\s*alter\s+table\s+.+?\bdrop\s+(?!(index|key)\b)/is',
        '/^\s*alter\s+table\s+.+?\bchange\s+/is',
        '/^\s*alter\s+table\s+.+?\bmodify\s+/is',
    ];

    public function __construct(
        private PendingMigrations $pending,
        private DatabaseManager $database,
        private Filesystem $files,
        private SchemaChangeClassifier $classifier,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public function violations(): array
    {
        $violations = [];

        foreach ($this->pending->files() as $name => $path) {
            $statements = $this->destructiveStatements($this->analyse($path));

            if ($statements !== []) {
                $violations[$name] = $statements;
            }
        }

        return $violations;
    }

    /**
     * @param  list<string>  $statements
     * @return list<string>
     */
    public function destructiveStatements(array $statements): array
    {
        $destructive = [];

        foreach ($statements as $statement) {
            if ($statement === self::UNANALYSABLE) {
                $destructive[] = $statement;

                continue;
            }

            $reason = $this->classifier->destructiveReason($statement);

            if ($reason !== null) {
                $destructive[] = "{$statement} ({$reason})";
            }
        }

        return $destructive;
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
    public function analyse(string $path): array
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
