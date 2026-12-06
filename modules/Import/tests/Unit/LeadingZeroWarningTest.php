<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Import\Parsing\ValueParser;
use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Services\RecordBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LeadingZeroWarningTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function cells(): iterable
    {
        yield 'postal code' => ['1051', true, false];
        yield 'six digit number' => ['123456', true, false];
        yield 'ten digits' => ['1234567890', true, false];
        yield 'eleven digits' => ['12345678123', true, true];
        yield 'twelve digits (UPC-A)' => ['123456789012', true, true];
        yield 'thirteen digits (EAN-13)' => ['5997412751155', true, true];
        yield 'fourteen digits (GTIN-14)' => ['15997412751152', true, true];
        yield 'fifteen digits' => ['159974127511521', true, false];
        yield 'thirteen digit text cell' => ['5997412751155', false, false];
    }

    #[DataProvider('cells')]
    public function test_only_numeric_cells_of_eleven_to_fourteen_digits_in_a_text_field_are_flagged(string $value, bool $numeric, bool $flagged): void
    {
        $builder = new RecordBuilder(new ValueParser);
        $built = $builder->build(2, [new ImportField('code', 'x', ImportFieldType::Text)], ['code' => 0], new SourceRow([$value], $numeric ? [0] : []), false);

        $codes = array_map(static fn ($issue): string => $issue->code, $built->issues);

        $this->assertSame($flagged, in_array('possible_lost_leading_zeros', $codes, true));
        $this->assertSame($value, $built->record->values['code']);
    }
}
