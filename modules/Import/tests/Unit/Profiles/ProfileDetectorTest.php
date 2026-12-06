<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit\Profiles;

use FountainTrade\Import\Profiles\ProfileDetector;
use FountainTrade\Import\Profiles\ProfileLoader;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Tests\Concerns\BuildsProfileFixtures;
use PHPUnit\Framework\TestCase;

final class ProfileDetectorTest extends TestCase
{
    use BuildsProfileFixtures;

    private function detector(): ProfileDetector
    {
        return new ProfileDetector(new ProfileRepository(new ProfileLoader));
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return array<int, list<string>>
     */
    private function top(array $rows): array
    {
        $top = [];

        foreach ($rows as $index => $cells) {
            if ($cells !== []) {
                $top[$index + 1] = array_map(static fn (mixed $cell): string => (string) $cell, $cells);
            }
        }

        return $top;
    }

    public function test_the_jutasoft_header_is_found_below_the_preface_rows(): void
    {
        $matches = $this->detector()->detect($this->top($this->jutasoftSheet([])), 'products', 'xlsx');

        $this->assertCount(1, $matches);
        $this->assertSame('jutasoft_stock_list', $matches[0]->profile->key);
        $this->assertSame(10, $matches[0]->headerRow);
    }

    public function test_the_axel_header_is_found_in_the_first_row_of_an_xls_file(): void
    {
        $workbook = $this->axelWorkbook([]);
        $matches = $this->detector()->detect($this->top($workbook['Munka2']), 'stock', 'xls');

        $this->assertCount(1, $matches);
        $this->assertSame('axelpro_product_export', $matches[0]->profile->key);
        $this->assertSame(1, $matches[0]->headerRow);
    }

    public function test_the_file_format_and_target_restrict_the_candidates(): void
    {
        $top = $this->top($this->jutasoftSheet([]));

        $this->assertSame([], $this->detector()->detect($top, 'products', 'csv'));
        $this->assertSame([], $this->detector()->detect($top, 'products', 'xls'));
        $this->assertSame([], $this->detector()->detect($top, 'customers', 'xlsx'));
    }

    public function test_a_file_missing_a_required_column_does_not_match(): void
    {
        $header = array_values(array_filter($this->axelHeader(), static fn (string $name): bool => $name !== 'Vonalkód'));

        $this->assertSame([], $this->detector()->detect([1 => $header], 'products', 'xls'));
    }

    public function test_the_header_must_be_within_the_search_window(): void
    {
        $top = array_fill(1, 25, ['Valami']);
        $top[22] = $this->axelHeader();

        $this->assertSame([], $this->detector()->detect($top, 'products', 'xls'));
    }

    public function test_header_names_match_without_accents_case_or_punctuation(): void
    {
        $header = array_map(static fn (string $name): string => mb_strtoupper(str_replace(['á', 'é', 'ó', 'ö', 'ő', 'ü', 'ű', 'í', 'ú'], ['a', 'e', 'o', 'o', 'o', 'u', 'u', 'i', 'u'], $name)), $this->axelHeader());

        $this->assertCount(1, $this->detector()->detect([1 => $header], 'products', 'xls'));
    }
}
