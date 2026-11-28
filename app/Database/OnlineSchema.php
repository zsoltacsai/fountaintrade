<?php

declare(strict_types=1);

namespace App\Database;

use App\Deploy\SchemaChangeClassifier;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class OnlineSchema
{
    /** @var list<int> */
    public const array UNSUPPORTED_ALTER_ERRORS = [1845, 1846];

    public const string IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/';

    public const string UNSAFE_SPECIFICATION = '/;|--|#|\/\*|\*\/|\\\\|\balgorithm\b|\block\b/i';

    /** @var array<string, string> */
    private const array IDEMPOTENT_DROPS = [
        '/^drop\s+(?:column\s+)?(?!(?:index|key|foreign|primary|constraint|check|column)\b)(?!if\s+exists\b)/i' => 'drop column if exists ',
        '/^drop\s+column\s+(?!if\s+exists\b)/i' => 'drop column if exists ',
        '/^drop\s+(?:index|key)\s+(?!if\s+exists\b)/i' => 'drop index if exists ',
        '/^drop\s+foreign\s+key\s+(?!if\s+exists\b)/i' => 'drop foreign key if exists ',
        '/^drop\s+constraint\s+(?!if\s+exists\b)/i' => 'drop constraint if exists ',
    ];

    /**
     * @param  Closure(Blueprint): mixed  $callback
     */
    public static function table(string $table, Closure $callback, OnlineAlgorithm $algorithm = OnlineAlgorithm::Instant, ?string $connection = null): void
    {
        $database = self::connection($connection);

        foreach (self::statements($database, $table, $callback, $algorithm) as $statement) {
            self::run($database, $statement, $algorithm);
        }
    }

    /**
     * @param  literal-string  $specification
     */
    public static function alter(string $table, string $specification, OnlineAlgorithm $algorithm = OnlineAlgorithm::Instant, ?string $connection = null): void
    {
        if (preg_match(self::IDENTIFIER, $table) !== 1) {
            throw new InvalidArgumentException("Not a table name: {$table}");
        }

        if (trim($specification) === '' || preg_match(self::UNSAFE_SPECIFICATION, $specification) === 1 || substr_count($specification, '`') % 2 !== 0) {
            throw new InvalidArgumentException('The ALTER TABLE specification contains a statement separator, a comment, an escape, an algorithm or lock clause, or an unbalanced identifier quote.');
        }

        $database = self::connection($connection);
        $wrapped = $database->getSchemaGrammar()->wrapTable($table);

        self::run($database, self::online("alter table {$wrapped} {$specification}", $algorithm), $algorithm);
    }

    /**
     * @param  Closure(Blueprint): mixed  $callback
     * @return list<string>
     */
    public static function statements(Connection $connection, string $table, Closure $callback, OnlineAlgorithm $algorithm): array
    {
        $statements = [];

        foreach ((new Blueprint($connection, $table, $callback))->toSql() as $statement) {
            $statements[] = self::online((string) $statement, $algorithm);
        }

        return $statements;
    }

    private static function online(string $statement, OnlineAlgorithm $algorithm): string
    {
        if (preg_match('/^\s*(alter\s+table\s+(?:`[^`]+`|\S+))\s+(.+?)[;\s]*$/is', $statement, $matches) !== 1) {
            throw OnlineDdlUnavailable::notAnAlterTable($statement);
        }

        $clauses = array_map(self::idempotent(...), SchemaChangeClassifier::clauses($matches[2]));

        return $matches[1].' '.implode(', ', $clauses).', '.$algorithm->clause();
    }

    private static function idempotent(string $clause): string
    {
        foreach (self::IDEMPOTENT_DROPS as $pattern => $replacement) {
            if (preg_match($pattern, $clause) === 1) {
                return (string) preg_replace($pattern, $replacement, $clause, 1);
            }
        }

        return $clause;
    }

    private static function run(Connection $connection, string $statement, OnlineAlgorithm $algorithm): void
    {
        try {
            $connection->statement($statement);
        } catch (QueryException $exception) {
            if (in_array((int) ($exception->errorInfo[1] ?? 0), self::UNSUPPORTED_ALTER_ERRORS, true)) {
                throw OnlineDdlUnavailable::forStatement($statement, $algorithm, $exception);
            }

            throw $exception;
        }
    }

    private static function connection(?string $connection): Connection
    {
        $database = DB::connection($connection);
        $database->getSchemaBuilder();

        return $database;
    }
}
