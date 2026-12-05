<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Import\Parsing\ValueParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValueParserTest extends TestCase
{
    /**
     * @return iterable<string, array{ImportFieldType, string, bool, string|int|bool|null}>
     */
    public static function cases(): iterable
    {
        yield 'empty cell is null' => [ImportFieldType::Text, '   ', true, null];
        yield 'text is trimmed' => [ImportFieldType::Text, "  Kovács Kft.\0 ", true, 'Kovács Kft.'];
        yield 'integer with spaces' => [ImportFieldType::Integer, '1 234', true, 1234];
        yield 'integer rejects text' => [ImportFieldType::Integer, '12a', false, null];
        yield 'decimal with hungarian format' => [ImportFieldType::Decimal, '1 234,50 Ft', true, '1234.50'];
        yield 'decimal with english format' => [ImportFieldType::Decimal, '1,234.50', true, '1234.50'];
        yield 'decimal thousands only' => [ImportFieldType::Decimal, '1.234', true, '1234'];
        yield 'decimal comma fraction' => [ImportFieldType::Decimal, '12,5', true, '12.5'];
        yield 'decimal rejects text' => [ImportFieldType::Decimal, 'abc', false, null];
        yield 'boolean hungarian yes' => [ImportFieldType::Boolean, 'Igen', true, true];
        yield 'boolean hungarian no' => [ImportFieldType::Boolean, 'nem', true, false];
        yield 'boolean rejects other' => [ImportFieldType::Boolean, 'talán', false, null];
        yield 'date iso' => [ImportFieldType::Date, '2026-12-05', true, '2026-12-05'];
        yield 'date hungarian with spaces' => [ImportFieldType::Date, '2026. 12. 05.', true, '2026-12-05'];
        yield 'date day first' => [ImportFieldType::Date, '05.12.2026', true, '2026-12-05'];
        yield 'date rejects impossible day' => [ImportFieldType::Date, '2026-02-31', false, null];
    }

    #[DataProvider('cases')]
    public function test_it_parses_values(ImportFieldType $type, string $raw, bool $valid, string|int|bool|null $expected): void
    {
        $parsed = (new ValueParser)->parse(new ImportField('field', 'label', $type), $raw);

        $this->assertSame($valid, $parsed->valid);
        $this->assertSame($expected, $parsed->value);
    }

    public function test_enum_values_match_by_normalized_value_and_alias(): void
    {
        $field = new ImportField(
            'type',
            'label',
            ImportFieldType::Enum,
            enumValues: ['private_person', 'domestic_company'],
            enumAliases: ['Magánszemély' => 'private_person', 'Belföldi cég' => 'domestic_company'],
        );
        $parser = new ValueParser;

        $this->assertSame('private_person', $parser->parse($field, 'Private Person')->value);
        $this->assertSame('private_person', $parser->parse($field, 'magánszemély')->value);
        $this->assertSame('domestic_company', $parser->parse($field, 'BELFÖLDI CÉG')->value);
        $this->assertFalse($parser->parse($field, 'partner')->valid);
    }
}
