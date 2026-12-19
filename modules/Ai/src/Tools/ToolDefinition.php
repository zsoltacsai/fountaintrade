<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

final readonly class ToolDefinition
{
    public const int MAX_ROWS_CAP = 500;

    /**
     * @param  array<string, mixed>  $inputSchema
     * @param  list<string>  $permissions
     * @param  list<string>  $outputFields
     * @param  array<string, int>  $textFields
     *
     * @throws InvalidToolDefinition
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
        public array $permissions,
        public string $module,
        public string $flag,
        public ToolRisk $risk,
        public DataCategory $category,
        public array $outputFields,
        public int $maxRows,
        public array $textFields = [],
        public ?string $personalSubject = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{2,47}$/', $name) !== 1) {
            throw InvalidToolDefinition::because('A tool name must be snake_case.');
        }

        if (trim($description) === '' || $permissions === [] || array_unique($permissions) !== $permissions) {
            throw InvalidToolDefinition::because('A tool needs a description and at least one distinct permission.');
        }

        if ($maxRows < 1 || $maxRows > self::MAX_ROWS_CAP) {
            throw InvalidToolDefinition::because('The row cap of a tool must be between 1 and '.self::MAX_ROWS_CAP.'.');
        }

        if ($outputFields === [] || array_unique($outputFields) !== $outputFields) {
            throw InvalidToolDefinition::because('A tool needs a distinct output field allowlist.');
        }

        foreach ($textFields as $field => $limit) {
            if (! in_array($field, $outputFields, true) || $limit < 1) {
                throw InvalidToolDefinition::because('A text field must be an allowlisted output field with a length cap.');
            }
        }

        if (($risk === ToolRisk::ReadPersonal) !== ($personalSubject !== null) || ($personalSubject !== null && preg_match('/^[a-z][a-z0-9_]{2,47}$/', $personalSubject) !== 1)) {
            throw InvalidToolDefinition::because('A read_personal tool, and only such a tool, names the subject type of the personal data it returns.');
        }

        InputSchema::assertWellFormed($inputSchema, $maxRows);
    }
}
