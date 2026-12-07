<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Reading\SpreadsheetFile;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SpreadsheetReadingTest extends TestCase
{
    use BuildsWorkbooks;

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    /**
     * @return array<int, SourceRow>
     */
    private function read(string $bytes, string $format, ?string $sheet = null): array
    {
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), $format);

        try {
            return iterator_to_array($file->guard()->select($sheet)->read('UTF-8', ';'));
        } finally {
            $file->close();
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'xlsx' => ['xlsx'];
        yield 'xls' => ['xls'];
    }

    #[DataProvider('formats')]
    public function test_an_axel_like_export_reads_the_first_non_empty_visible_sheet_with_float_codes_as_plain_text(string $format): void
    {
        $bytes = $this->workbookBytes(['Munka1' => [], 'Munka2' => $this->axelRows(4)], $format);
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), $format);

        $this->assertSame('Munka2', $file->defaultSheet());
        $this->assertSame(['Munka1', 'Munka2'], array_column($file->selectableSheets(), 'name'));

        $rows = iterator_to_array($file->select(null)->read('UTF-8', ';'));

        $this->assertSame([1, 2, 3, 4, 5], array_keys($rows));
        $this->assertSame('Vonalkód', $rows[1]->cells[10]);
        $this->assertSame('Termék 1', $rows[2]->cells[0]);
        $this->assertSame('1001', $rows[2]->cells[1]);
        $this->assertSame('', $rows[3]->cells[1]);
        $this->assertSame('5997412751155', $rows[2]->cells[10]);
        $this->assertContains(10, $rows[2]->numeric);
        $this->assertContains(1, $rows[2]->numeric);
        $this->assertSame('124.5', $rows[2]->cells[5]);
        $this->assertSame('11', $rows[2]->cells[3]);
        $file->close();
    }

    #[DataProvider('formats')]
    public function test_hidden_sheets_are_not_selectable(string $format): void
    {
        $bytes = $this->workbookBytes(['Secret' => [['a']], 'Open' => [['b']]], $format, ['Secret']);
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), $format);

        $this->assertSame(['Open'], array_column($file->selectableSheets(), 'name'));
        $this->assertSame('Open', $file->defaultSheet());

        $this->expectException(ImportRunException::class);
        $this->expectExceptionMessage('sheet_unavailable');
        $file->select('Secret');
    }

    #[DataProvider('formats')]
    public function test_a_workbook_without_visible_sheets_is_refused(string $format): void
    {
        $bytes = $this->workbookBytes(['Only' => [['a']]], $format, ['Only']);
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), $format);

        $this->expectException(ImportRunException::class);
        $this->expectExceptionMessage('sheet_unavailable');
        $file->select(null);
    }

    #[DataProvider('formats')]
    public function test_cell_types_are_normalised_without_guessing(string $format): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [
            ['text', '0123456789', true, false, 5.0, 12.5, 0.1, 1234567.891, -7, 98765432109.0, null, 'last'],
        ]], $format), $format);

        $this->assertSame(['text', '0123456789', 'TRUE', 'FALSE', '5', '12.5', '0.1', '1234567.891', '-7', '98765432109', '', 'last'], $rows[1]->cells);
        $this->assertSame([4, 5, 6, 7, 8, 9], $rows[1]->numeric);
    }

    #[DataProvider('formats')]
    public function test_text_cells_keep_leading_zeros_and_are_not_numeric(string $format): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [['00123', '5997412751154']]], $format), $format);

        $this->assertSame(['00123', '5997412751154'], $rows[1]->cells);
        $this->assertSame([], $rows[1]->numeric);
    }

    public function test_a_formula_cell_yields_its_stored_result_and_is_flagged_without_being_evaluated(): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [[2, 3, ['formula' => '=A1+B1'], ['formula' => '=HYPERLINK("http://127.0.0.1:9/x","y")']]]]), 'xlsx');

        $this->assertSame('5', $rows[1]->cells[2]);
        $this->assertSame([2, 3], $rows[1]->formulas);
    }

    public function test_a_formula_without_a_stored_result_reads_as_empty_instead_of_being_calculated(): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [[2, 3, ['formula' => '=A1+B1']]]], 'xlsx', [], false, false), 'xlsx');

        $this->assertSame('', $rows[1]->cells[2]);
        $this->assertSame([2], $rows[1]->formulas);
    }

    public function test_formula_like_text_cells_are_kept_as_literal_text(): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [['=cmd|calc', '+36301234567', '@SUM(1)', '-5% akció']]]), 'xlsx');

        $this->assertSame(['=cmd|calc', '+36301234567', '@SUM(1)', '-5% akció'], $rows[1]->cells);
        $this->assertSame([], $rows[1]->formulas);
    }

    public function test_the_workbook_date_system_is_reported(): void
    {
        $this->assertFalse($this->read($this->workbookBytes(['S' => [[45000]]]), 'xlsx')[1]->date1904);
        $this->assertTrue($this->read($this->workbookBytes(['S' => [[45000]]], 'xlsx', [], true), 'xlsx')[1]->date1904);
        $this->assertFalse($this->read($this->workbookBytes(['S' => [[45000]]]), 'xlsx')[1]->date1904);
    }

    #[DataProvider('formats')]
    public function test_sparse_rows_keep_their_sheet_row_numbers_and_empty_rows_are_skipped(string $format): void
    {
        $rows = $this->read($this->workbookBytes(['S' => [['a'], [], [], ['b', null, 'c']]], $format), $format);

        $this->assertSame([1, 4], array_keys($rows));
        $this->assertSame(['b', '', 'c'], $rows[4]->cells);
    }

    #[DataProvider('formats')]
    public function test_a_sheet_larger_than_one_window_is_read_completely_and_in_order(string $format): void
    {
        config(['import.spreadsheet.window_cells' => 10]);

        $data = [];

        for ($index = 1; $index <= 450; $index++) {
            $data[] = ['row '.$index, $index];
        }

        $rows = $this->read($this->workbookBytes(['S' => $data], $format), $format);

        $this->assertCount(450, $rows);
        $this->assertSame(range(1, 450), array_keys($rows));
        $this->assertSame('row 450', $rows[450]->cells[0]);
        $this->assertSame('301', $rows[301]->cells[1]);
    }

    public function test_the_number_formatter_never_returns_exponent_notation_for_codes(): void
    {
        $this->assertSame('5997412751154', SpreadsheetFile::number(5997412751154.0));
        $this->assertSame('1', SpreadsheetFile::number(1.0));
        $this->assertSame('0.3', SpreadsheetFile::number(0.1 + 0.2));
        $this->assertSame('', SpreadsheetFile::number(INF));
        $this->assertSame('1000000000000000000000', SpreadsheetFile::number(1.0e21));
        $this->assertSame('0.000001', SpreadsheetFile::number(0.000001));
    }

    public function test_the_limits_of_the_selected_sheet_are_enforced(): void
    {
        $bytes = $this->workbookBytes(['S' => [['a', 'b', 'c'], ['1', '2', '3']]]);
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), 'xlsx');

        config(['import.max_columns' => 2]);
        $this->assertThrowsImport('too_many_columns', static fn () => $file->select(null)->assertWithinLimits());

        config(['import.max_columns' => 200, 'import.max_rows' => -19]);
        $this->assertThrowsImport('too_many_rows', static fn () => $file->select(null)->assertWithinLimits());

        config(['import.max_rows' => 100000, 'import.max_cells' => 5]);
        $this->assertThrowsImport('too_many_cells', static fn () => $file->select(null)->assertWithinLimits());
    }

    public function test_a_timeout_stops_the_read(): void
    {
        $bytes = $this->workbookBytes(['S' => $this->axelRows(3)]);

        config(['import.spreadsheet.max_seconds' => -1]);
        $this->assertThrowsImport('spreadsheet_timeout', fn () => $this->read($bytes, 'xlsx'));

    }

    public function test_the_memory_ceiling_measures_growth_during_the_read_and_not_the_process_size(): void
    {
        $bytes = $this->workbookBytes(['S' => $this->axelRows(250)]);

        config(['import.spreadsheet.max_memory_bytes' => 20 * 1048576, 'import.spreadsheet.window_cells' => 100]);

        $ballast = str_repeat('x', 48 * 1048576);
        $this->assertCount(251, $this->read($bytes, 'xlsx'));
        unset($ballast);

        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), 'xlsx');

        try {
            $rows = $file->guard()->select(null)->read('UTF-8', ';');
            $rows->current();
            $growth = str_repeat('y', 48 * 1048576);

            $this->assertThrowsImport('spreadsheet_too_large', static fn () => iterator_to_array($rows));
            unset($growth);
        } finally {
            $file->close();
        }
    }

    private function assertThrowsImport(string $code, callable $callback): void
    {
        try {
            $callback();
        } catch (ImportRunException $exception) {
            $this->assertSame($code, $exception->codeName);

            return;
        }

        $this->fail('Expected '.$code);
    }
}
