<?php

declare(strict_types=1);

namespace App\Deploy;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

final readonly class SchemaChangeClassifier
{
    /** @var list<string> */
    public const array INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'];

    public function __construct(private DatabaseManager $database) {}

    public function destructiveReason(string $statement, ?string $connectionName = null): ?string
    {
        if (preg_match('/^\s*alter\s+table\s+`?([A-Za-z0-9_]+)`?\s+(.+)$/is', $statement, $matches) !== 1) {
            return DestructiveMigrationGuard::isDestructive($statement) ? 'destructive statement' : null;
        }

        $table = $matches[1];
        $connection = $this->database->connection($connectionName);

        foreach (self::clauses(self::withoutOnlineClause($matches[2])) as $clause) {
            $reason = $this->clauseReason($connection, $table, $clause);

            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function clauses(string $body): array
    {
        $clauses = [];
        $current = '';
        $depth = 0;
        $quote = null;

        foreach (str_split($body) as $character) {
            if ($quote !== null) {
                $current .= $character;
                $quote = $character === $quote ? null : $quote;

                continue;
            }

            if ($character === "'" || $character === '"' || $character === '`') {
                $quote = $character;
            } elseif ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                $depth--;
            } elseif ($character === ',' && $depth === 0) {
                $clauses[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $clauses[] = trim($current);

        return array_values(array_filter($clauses, static fn (string $clause): bool => $clause !== ''));
    }

    public static function withoutOnlineClause(string $body): string
    {
        return (string) preg_replace('/,\s*algorithm\s*=\s*\w+(\s*,\s*lock\s*=\s*\w+)?\s*;?\s*$/i', '', trim($body));
    }

    private function clauseReason(Connection $connection, string $table, string $clause): ?string
    {
        if (preg_match('/^modify\s+(?:column\s+)?`([^`]+)`\s+(.+)$/is', $clause, $matches) === 1) {
            return $this->modifyReason($connection, $table, $matches[1], trim($matches[2]));
        }

        if (preg_match('/^drop\s+(?:index|key)\s+(?:if\s+exists\s+)?`([^`]+)`$/i', $clause, $matches) === 1) {
            return $this->dropIndexReason($connection, $table, $matches[1]);
        }

        return DestructiveMigrationGuard::isDestructive("alter table `{$table}` {$clause}") ? "destructive clause: {$clause}" : null;
    }

    private function dropIndexReason(Connection $connection, string $table, string $index): ?string
    {
        foreach ($connection->getSchemaBuilder()->getIndexes($table) as $existing) {
            if (strcasecmp((string) $existing['name'], $index) === 0) {
                return ($existing['unique'] || $existing['primary'])
                    ? "dropping the unique or primary index {$index} belongs to a contract migration"
                    : null;
            }
        }

        return "the index {$index} is not in the current schema of {$table}";
    }

    private function modifyReason(Connection $connection, string $table, string $column, string $definition): ?string
    {
        $current = null;

        foreach ($connection->getSchemaBuilder()->getColumns($table) as $existing) {
            if (strcasecmp((string) $existing['name'], $column) === 0) {
                $current = $existing;
            }
        }

        if ($current === null) {
            return "{$table}.{$column} is not in the current schema; only an existing column can be relaxed";
        }

        $new = self::parseType($definition);
        $old = self::parseType((string) $current['type']);

        if ($new === null || $old === null) {
            return "{$table}.{$column}: the column definition cannot be analysed";
        }

        $flags = strtolower((string) preg_replace('/\s+/', ' ', trim($new['rest'])));

        if (! in_array($flags, ['null', 'not null'], true)) {
            return "{$table}.{$column}: an expand change may only make the column nullable or a varchar longer (found: {$flags})";
        }

        if ($new['name'] !== $old['name'] || $new['unsigned'] !== $old['unsigned']) {
            return "{$table}.{$column}: the type changes from {$current['type']} to {$new['name']}";
        }

        if ($new['name'] === 'varchar') {
            if ((int) $new['parameters'] < (int) $old['parameters']) {
                return "{$table}.{$column}: varchar shrinks from {$old['parameters']} to {$new['parameters']}";
            }
        } elseif (! in_array($new['name'], self::INTEGER_TYPES, true) && $new['parameters'] !== $old['parameters']) {
            return "{$table}.{$column}: the type changes from {$current['type']} to {$new['name']}({$new['parameters']})";
        }

        if ($flags === 'not null' && $current['nullable'] === true) {
            return "{$table}.{$column}: NULL becomes NOT NULL";
        }

        $default = $current['default'];

        if ($default !== null && strtoupper((string) $default) !== 'NULL') {
            return "{$table}.{$column}: the column has a default that the change would remove";
        }

        $collation = $current['collation'] ?? null;
        $connectionCollation = $connection->getConfig('collation');

        if (is_string($collation) && is_string($connectionCollation) && strcasecmp($collation, $connectionCollation) !== 0) {
            return "{$table}.{$column}: the change would reset the collation {$collation}";
        }

        return null;
    }

    /**
     * @return array{name: string, parameters: string, unsigned: bool, rest: string}|null
     */
    private static function parseType(string $definition): ?array
    {
        if (preg_match('/^([a-z]+)\s*(?:\(([^)]*)\))?((?:\s+unsigned)?)(.*)$/is', trim($definition), $matches) !== 1) {
            return null;
        }

        return [
            'name' => strtolower($matches[1]),
            'parameters' => str_replace(' ', '', $matches[2]),
            'unsigned' => trim($matches[3]) !== '',
            'rest' => $matches[4],
        ];
    }
}
