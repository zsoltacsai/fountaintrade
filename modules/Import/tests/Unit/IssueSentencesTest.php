<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Import\Support\IssueSentences;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class IssueSentencesTest extends TestCase
{
    public function test_a_specific_code_names_the_row_and_the_field(): void
    {
        $sentence = IssueSentences::sentence('required_missing', 'customers', 5, 'sku', ['sku' => 'SKU'], 'en');

        $this->assertSame('Row 5 is missing SKU.', $sentence);
    }

    public function test_the_hungarian_sentence_uses_the_same_placeholders(): void
    {
        $sentence = IssueSentences::sentence('invalid_value', 'customers', 12, 'email', ['email' => 'E-mail'], 'hu');

        $this->assertSame('A(z) 12. sorban a(z) E-mail értéke nem érvényes.', $sentence);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function specificSentences(): array
    {
        return [
            'value_too_long en' => ['value_too_long', 'en', 'The City value in row 9 is too long.'],
            'value_too_long hu' => ['value_too_long', 'hu', 'A(z) 9. sorban a(z) City értéke túl hosszú.'],
            'duplicate_key_in_file en' => ['duplicate_key_in_file', 'en', 'The City value in row 9 already appears earlier in the file.'],
            'duplicate_key_in_file hu' => ['duplicate_key_in_file', 'hu', 'A(z) 9. sorban a(z) City értéke korábban már szerepel a fájlban.'],
            'formula_like_value en' => ['formula_like_value', 'en', 'The City value in row 9 starts with a formula character; it is imported as text.'],
            'formula_like_value hu' => ['formula_like_value', 'hu', 'A(z) 9. sorban a(z) City értéke képletjellel kezdődik; szövegként kerül be.'],
        ];
    }

    #[DataProvider('specificSentences')]
    public function test_every_specific_code_has_its_own_sentence_in_both_languages(string $code, string $locale, string $expected): void
    {
        $this->assertSame($expected, IssueSentences::sentence($code, 'customers', 9, 'city', ['city' => 'City'], $locale));
    }

    public function test_other_codes_combine_the_row_the_field_and_the_message(): void
    {
        $sentence = IssueSentences::sentence('missing_key', 'customers', 7, 'email', ['email' => 'E-mail'], 'en');

        $this->assertStringContainsString('7', $sentence);
        $this->assertStringContainsString('E-mail', $sentence);
        $this->assertStringContainsString('no identifying', strtolower($sentence));
    }

    public function test_without_a_field_only_the_row_and_the_message_are_used(): void
    {
        $sentence = IssueSentences::sentence('missing_key', 'customers', 7, null, [], 'en');

        $this->assertSame('Row 7: '.__('import::issues.missing_key', [], 'en'), $sentence);
    }

    public function test_an_unknown_field_key_is_shown_as_it_is(): void
    {
        $sentence = IssueSentences::sentence('required_missing', 'customers', 3, 'legacy_code', [], 'en');

        $this->assertSame('Row 3 is missing legacy_code.', $sentence);
    }

    public function test_field_labels_are_translated_for_the_requested_locale(): void
    {
        $labels = IssueSentences::fieldLabels([new ImportField('name', 'customers::import.fields.name')], 'hu');

        $this->assertSame(['name' => (string) __('customers::import.fields.name', [], 'hu')], $labels);
    }
}
