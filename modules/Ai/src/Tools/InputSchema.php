<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use DateTimeImmutable;

final class InputSchema
{
    public const int MAX_STRING_LENGTH = 2000;

    public const int MAX_ARRAY_ITEMS = 100;

    private const array TYPES = ['string', 'integer', 'boolean', 'array'];

    private const array IDENTITY_WORDS = ['tenant', 'company', 'organisation', 'organization', 'user', 'owner', 'actor', 'principal'];

    /**
     * @param  array<string, mixed>  $schema
     *
     * @throws InvalidToolDefinition
     */
    public static function assertWellFormed(array $schema, int $maxRows): void
    {
        if (($schema['type'] ?? null) !== 'object' || ($schema['additionalProperties'] ?? null) !== false) {
            throw InvalidToolDefinition::because('The input schema must be a closed object (additionalProperties false).');
        }

        $properties = $schema['properties'] ?? null;

        if (! is_array($properties)) {
            throw InvalidToolDefinition::because('The input schema must list its properties.');
        }

        foreach ($properties as $name => $property) {
            if (! is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) !== 1) {
                throw InvalidToolDefinition::because('An input property name must be snake_case.');
            }

            if (self::namesAnIdentity($name)) {
                throw InvalidToolDefinition::because('A tool input must never carry a tenant or user identifier.');
            }

            if (! is_array($property)) {
                throw InvalidToolDefinition::because('An input property must be a schema.');
            }

            self::assertPropertyBounded($property, $maxRows, $name === 'limit');
        }

        $required = $schema['required'] ?? [];

        if (! is_array($required) || ! array_is_list($required) || array_unique($required, SORT_REGULAR) !== $required) {
            throw InvalidToolDefinition::because('The required input properties must be a list without duplicates.');
        }

        foreach ($required as $name) {
            if (! is_string($name) || ! array_key_exists($name, $properties)) {
                throw InvalidToolDefinition::because('A required input property is not declared.');
            }
        }
    }

    private static function namesAnIdentity(string $name): bool
    {
        $compact = str_replace('_', '', $name);

        foreach (self::IDENTITY_WORDS as $word) {
            if (in_array($word, explode('_', $name), true) || in_array($compact, [$word, $word.'id', $word.'ids', $word.'s'], true)) {
                return true;
            }
        }

        return preg_match('/tenant|company|organi[sz]ation/', $name) === 1;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $input
     * @return list<string>
     */
    public static function violations(array $schema, array $input): array
    {
        $properties = $schema['properties'];
        $violations = [];

        foreach (array_keys($input) as $key) {
            if (! is_string($key) || ! array_key_exists($key, $properties)) {
                $violations[] = is_string($key) ? mb_substr($key, 0, 40) : '(unnamed)';
            }
        }

        foreach ($schema['required'] ?? [] as $required) {
            if (! array_key_exists($required, $input)) {
                $violations[] = $required;
            }
        }

        foreach ($properties as $name => $property) {
            if (array_key_exists($name, $input) && ! self::valid($property, $input[$name])) {
                $violations[] = $name;
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private static function assertPropertyBounded(array $property, int $maxRows, bool $isLimit): void
    {
        $type = $property['type'] ?? null;

        if (! in_array($type, self::TYPES, true)) {
            throw InvalidToolDefinition::because('An input property has an unsupported type.');
        }

        if ($type === 'string') {
            $maxLength = $property['maxLength'] ?? null;

            if (! is_int($maxLength) || $maxLength < 1 || $maxLength > self::MAX_STRING_LENGTH) {
                throw InvalidToolDefinition::because('A string input must have a maxLength between 1 and '.self::MAX_STRING_LENGTH.'.');
            }
        }

        if ($type === 'integer') {
            if (! is_int($property['minimum'] ?? null) || ! is_int($property['maximum'] ?? null)) {
                throw InvalidToolDefinition::because('An integer input must have a minimum and a maximum.');
            }

            if ($isLimit && $property['maximum'] > $maxRows) {
                throw InvalidToolDefinition::because('A limit input must not exceed the row cap of the tool.');
            }
        }

        if ($type === 'array') {
            $items = $property['items'] ?? null;

            $maxItems = $property['maxItems'] ?? null;

            if (! is_int($maxItems) || $maxItems < 1 || $maxItems > self::MAX_ARRAY_ITEMS || ! is_array($items) || ($items['type'] ?? null) === 'array') {
                throw InvalidToolDefinition::because('An array input must have maxItems between 1 and '.self::MAX_ARRAY_ITEMS.' and flat items.');
            }

            self::assertPropertyBounded($items, $maxRows, false);
        }
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private static function valid(array $property, mixed $value): bool
    {
        return match ($property['type']) {
            'string' => self::validString($property, $value),
            'integer' => is_int($value) && $value >= $property['minimum'] && $value <= $property['maximum'],
            'boolean' => is_bool($value),
            'array' => self::validArray($property, $value),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private static function validString(array $property, mixed $value): bool
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || preg_match('/\p{Cc}/u', $value) === 1) {
            return false;
        }

        $length = mb_strlen($value);

        if ($length > $property['maxLength'] || $length < ($property['minLength'] ?? 0)) {
            return false;
        }

        if (isset($property['enum']) && ! in_array($value, $property['enum'], true)) {
            return false;
        }

        if (($property['format'] ?? null) === 'date') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $date !== false && $date->format('Y-m-d') === $value;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private static function validArray(array $property, mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        if (count($value) > $property['maxItems'] || count($value) < ($property['minItems'] ?? 0)) {
            return false;
        }

        foreach ($value as $item) {
            if (! self::valid($property['items'], $item)) {
                return false;
            }
        }

        return true;
    }
}
