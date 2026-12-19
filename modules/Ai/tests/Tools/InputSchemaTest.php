<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tools\InputSchema;
use FountainTrade\Ai\Tools\InvalidToolDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InputSchemaTest extends TestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 5],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            'active' => ['type' => 'boolean'],
            'kind' => ['type' => 'string', 'maxLength' => 8, 'enum' => ['a', 'b']],
            'day' => ['type' => 'string', 'format' => 'date', 'maxLength' => 10],
            'ids' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9], 'maxItems' => 2],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 5], 'maxItems' => 2],
        ],
        'required' => ['query'],
        'additionalProperties' => false,
    ];

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function inputs(): iterable
    {
        yield 'minimal valid input' => [['query' => 'abc'], []];
        yield 'full valid input' => [['query' => 'abc', 'limit' => 10, 'active' => false, 'kind' => 'a', 'day' => '2026-02-28', 'ids' => [1, 9]], []];
        yield 'missing required' => [[], ['query']];
        yield 'unknown field' => [['query' => 'abc', 'tenant_id' => 7], ['tenant_id']];
        yield 'string too short' => [['query' => 'a'], ['query']];
        yield 'string too long' => [['query' => 'abcdef'], ['query']];
        yield 'number for a string' => [['query' => 123], ['query']];
        yield 'numeric string for an integer' => [['query' => 'abc', 'limit' => '5'], ['limit']];
        yield 'float for an integer' => [['query' => 'abc', 'limit' => 5.0], ['limit']];
        yield 'integer below the minimum' => [['query' => 'abc', 'limit' => 0], ['limit']];
        yield 'integer above the maximum' => [['query' => 'abc', 'limit' => 11], ['limit']];
        yield 'string for a boolean' => [['query' => 'abc', 'active' => 'yes'], ['active']];
        yield 'value outside the enum' => [['query' => 'abc', 'kind' => 'c'], ['kind']];
        yield 'impossible date' => [['query' => 'abc', 'day' => '2026-02-30'], ['day']];
        yield 'malformed date' => [['query' => 'abc', 'day' => '28/02/2026'], ['day']];
        yield 'too many items' => [['query' => 'abc', 'ids' => [1, 2, 3]], ['ids']];
        yield 'item out of range' => [['query' => 'abc', 'ids' => [10]], ['ids']];
        yield 'object instead of a list' => [['query' => 'abc', 'ids' => ['a' => 1]], ['ids']];
        yield 'bell character' => [['query' => "ab\x07c"], ['query']];
        yield 'newline' => [['query' => "ab\ncd"], ['query']];
        yield 'tab' => [['query' => "ab\tcd"], ['query']];
        yield 'null byte' => [['query' => "ab\x00c"], ['query']];
        yield 'delete character' => [['query' => "ab\x7Fc"], ['query']];
        yield 'c1 control character' => [['query' => "ab\u{0085}c"], ['query']];
        yield 'control character in an array item' => [['query' => 'abc', 'tags' => ["x\x07"]], ['tags']];
        yield 'accented text' => [['query' => 'árvíz'], []];
        yield 'invalid utf-8' => [['query' => "ab\xC3\x28"], ['query']];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $expected
     */
    #[DataProvider('inputs')]
    public function test_it_reports_the_violating_fields_only(array $input, array $expected): void
    {
        $this->assertSame($expected, InputSchema::violations(self::SCHEMA, $input));
    }

    public function test_the_reference_schema_is_well_formed(): void
    {
        InputSchema::assertWellFormed(self::SCHEMA, 25);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedSchemas(): iterable
    {
        $closed = ['type' => 'object', 'additionalProperties' => false];

        yield 'open object' => [['type' => 'object', 'properties' => []]];
        yield 'no properties' => [$closed];
        yield 'tenant property' => [[...$closed, 'properties' => ['tenant_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'camel case tenant property' => [[...$closed, 'properties' => ['tenantId' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'badly named property' => [[...$closed, 'properties' => ['Query' => ['type' => 'boolean']]]];
        yield 'unsupported type' => [[...$closed, 'properties' => ['q' => ['type' => 'object']]]];
        yield 'unbounded string' => [[...$closed, 'properties' => ['q' => ['type' => 'string']]]];
        yield 'unbounded integer' => [[...$closed, 'properties' => ['n' => ['type' => 'integer']]]];
        yield 'unbounded array' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'items' => ['type' => 'boolean']]]]];
        yield 'nested array' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'array']]]]];
        yield 'limit above the row cap' => [[...$closed, 'properties' => ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 26]]]];
        yield 'user property' => [[...$closed, 'properties' => ['user_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'bare user property' => [[...$closed, 'properties' => ['user' => ['type' => 'string', 'maxLength' => 9]]]];
        yield 'compact user property' => [[...$closed, 'properties' => ['userid' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'owner property' => [[...$closed, 'properties' => ['owner' => ['type' => 'string', 'maxLength' => 9]]]];
        yield 'actor property' => [[...$closed, 'properties' => ['actor_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'principal property' => [[...$closed, 'properties' => ['principal' => ['type' => 'string', 'maxLength' => 9]]]];
        yield 'user inside a longer name' => [[...$closed, 'properties' => ['created_by_user' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]];
        yield 'zero string length' => [[...$closed, 'properties' => ['q' => ['type' => 'string', 'maxLength' => 0]]]];
        yield 'negative string length' => [[...$closed, 'properties' => ['q' => ['type' => 'string', 'maxLength' => -5]]]];
        yield 'string length above the ceiling' => [[...$closed, 'properties' => ['q' => ['type' => 'string', 'maxLength' => InputSchema::MAX_STRING_LENGTH + 1]]]];
        yield 'zero array items' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'maxItems' => 0, 'items' => ['type' => 'boolean']]]]];
        yield 'negative array items' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'maxItems' => -1, 'items' => ['type' => 'boolean']]]]];
        yield 'array items above the ceiling' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'maxItems' => InputSchema::MAX_ARRAY_ITEMS + 1, 'items' => ['type' => 'boolean']]]]];
        yield 'item string without a bound' => [[...$closed, 'properties' => ['l' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string']]]]];
        yield 'required as a string' => [[...$closed, 'properties' => ['q' => ['type' => 'boolean']], 'required' => 'q']];
        yield 'required as a map' => [[...$closed, 'properties' => ['q' => ['type' => 'boolean']], 'required' => ['first' => 'q']]];
        yield 'duplicate required' => [[...$closed, 'properties' => ['q' => ['type' => 'boolean']], 'required' => ['q', 'q']]];
        yield 'numeric required' => [[...$closed, 'properties' => ['q' => ['type' => 'boolean']], 'required' => [1]]];
        yield 'undeclared required' => [[...$closed, 'properties' => [], 'required' => ['ghost']]];
    }

    public function test_the_ceilings_themselves_and_innocent_names_are_accepted(): void
    {
        InputSchema::assertWellFormed([
            'type' => 'object',
            'properties' => [
                'factor' => ['type' => 'string', 'maxLength' => InputSchema::MAX_STRING_LENGTH],
                'ownership_note' => ['type' => 'boolean'],
                'ids' => ['type' => 'array', 'maxItems' => InputSchema::MAX_ARRAY_ITEMS, 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]],
            ],
            'required' => ['factor', 'ids'],
            'additionalProperties' => false,
        ], 25);

        $this->addToAssertionCount(1);
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    #[DataProvider('malformedSchemas')]
    public function test_it_rejects_a_malformed_schema(array $schema): void
    {
        $this->expectException(InvalidToolDefinition::class);

        InputSchema::assertWellFormed($schema, 25);
    }
}
