<?php

declare(strict_types=1);

namespace App\Database;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

final class OnlineSchema
{
    /** @var list<int> */
    public const array UNSUPPORTED_ALTER_ERRORS = [1845, 1846];

    /**
     * @param  Closure(Blueprint): void  $callback
     */
    public static function table(string $table, Closure $callback, OnlineAlgorithm $algorithm = OnlineAlgorithm::Instant, ?string $connection = null): void
    {
        $database = self::connection($connection);

        foreach (self::statements($database, $table, $callback, $algorithm) as $statement) {
            self::run($database, $statement, $algorithm);
        }
    }

    public static function alter(string $table, string $specification, OnlineAlgorithm $algorithm = OnlineAlgorithm::Instant, ?string $connection = null): void
    {
        $database = self::connection($connection);
        $wrapped = $database->getSchemaGrammar()->wrapTable($table);

        self::run($database, "alter table {$wrapped} {$specification}, {$algorithm->clause()}", $algorithm);
    }

    /**
     * @param  Closure(Blueprint): void  $callback
     * @return list<string>
     */
    public static function statements(Connection $connection, string $table, Closure $callback, OnlineAlgorithm $algorithm): array
    {
        $statements = [];

        foreach ((new Blueprint($connection, $table, $callback))->toSql() as $statement) {
            if (preg_match('/^\s*alter\s+table\s/i', (string) $statement) !== 1) {
                throw OnlineDdlUnavailable::notAnAlterTable((string) $statement);
            }

            $statements[] = rtrim((string) $statement, "; \n\t").', '.$algorithm->clause();
        }

        return $statements;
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
        return DB::connection($connection);
    }
}
