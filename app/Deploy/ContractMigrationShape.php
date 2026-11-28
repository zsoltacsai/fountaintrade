<?php

declare(strict_types=1);

namespace App\Deploy;

final class ContractMigrationShape
{
    /**
     * @param  list<string>  $statements
     */
    public static function problem(array $statements): ?string
    {
        if (count($statements) !== 1) {
            return sprintf('a contract migration removes exactly one element in one statement (found %d statements)', count($statements));
        }

        $statement = trim($statements[0]);

        if (preg_match('/^drop\s+table\s+/i', $statement) === 1) {
            return preg_match('/^drop\s+table\s+if\s+exists\s+/i', $statement) === 1
                ? null
                : 'drop the table with Schema::dropIfExists() so that a retry is idempotent';
        }

        if (preg_match('/^alter\s+table\s+(?:`[^`]+`|\S+)\s+(.+)$/is', $statement, $matches) !== 1) {
            return null;
        }

        $clauses = SchemaChangeClassifier::clauses(SchemaChangeClassifier::withoutOnlineClause($matches[1]));

        if (count($clauses) !== 1) {
            return sprintf('a contract migration removes exactly one element (found %d clauses)', count($clauses));
        }

        if (preg_match('/^drop\s+/i', $clauses[0]) === 1 && preg_match('/^drop\s+(?:column|index|key|foreign\s+key|constraint)\s+if\s+exists\s+/i', $clauses[0]) !== 1) {
            return 'the drop is not idempotent; use OnlineSchema::table(), which drops with IF EXISTS';
        }

        return null;
    }
}
