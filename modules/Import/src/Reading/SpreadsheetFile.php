<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use FountainTrade\Import\Support\ImportRunException;
use Generator;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

final class SpreadsheetFile implements TabularFile
{
    public const string XLSX = 'xlsx';

    public const string XLS = 'xls';

    private ?string $sheet = null;

    private bool $guarded = false;

    /**
     * @var list<array{name: string, rows: int, columns: int, visible: bool}>|null
     */
    private ?array $sheets = null;

    private function __construct(
        private readonly string $path,
        private readonly string $format,
        private readonly bool $owned,
    ) {}

    /**
     * @param  resource  $source
     */
    public static function copyOf($source, string $format): self
    {
        $path = tempnam(sys_get_temp_dir(), 'ftimp');

        if ($path === false) {
            throw new ImportRunException('storage_unavailable', 500);
        }

        $target = fopen($path, 'wb');

        if ($target === false) {
            @unlink($path);

            throw new ImportRunException('storage_unavailable', 500);
        }

        stream_copy_to_stream($source, $target);
        fclose($target);

        return new self($path, $format, true);
    }

    public static function ofPath(string $path, string $format): self
    {
        return new self($path, $format, false);
    }

    public function guard(?string $verdictKey = null): self
    {
        if ($this->guarded) {
            return $this;
        }

        if ($verdictKey !== null && Cache::has($verdictKey)) {
            $this->guarded = true;

            return $this;
        }

        try {
            if ($this->format === self::XLSX) {
                ArchiveGuard::assertSafe($this->path);
            } else {
                OleGuard::assertSane($this->path);
            }
        } catch (Throwable $exception) {
            throw $this->translate($exception);
        }

        $this->guarded = true;

        if ($verdictKey !== null) {
            Cache::put($verdictKey, true, now()->addDays(max(1, (int) config('import.file_retention_days', 7))));
        }

        return $this;
    }

    public function close(): void
    {
        if ($this->owned && is_file($this->path)) {
            @unlink($this->path);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return list<array{name: string, rows: int, columns: int, visible: bool}>
     */
    public function sheets(): array
    {
        if ($this->sheets !== null) {
            return $this->sheets;
        }

        $this->guard();

        $sheets = [];

        try {
            foreach ($this->reader()->listWorksheetInfo($this->path) as $info) {
                $sheets[] = [
                    'name' => (string) $info['worksheetName'],
                    'rows' => (int) $info['totalRows'],
                    'columns' => (int) $info['totalColumns'],
                    'visible' => (string) $info['sheetState'] === 'visible',
                ];
            }
        } catch (Throwable $exception) {
            throw $this->translate($exception);
        }

        return $this->sheets = $sheets;
    }

    /**
     * @return list<array{name: string, rows: int, columns: int}>
     */
    public function selectableSheets(): array
    {
        $selectable = [];

        foreach ($this->sheets() as $sheet) {
            if ($sheet['visible']) {
                $selectable[] = ['name' => $sheet['name'], 'rows' => $sheet['rows'], 'columns' => $sheet['columns']];
            }
        }

        return $selectable;
    }

    public function defaultSheet(): ?string
    {
        $selectable = $this->selectableSheets();

        foreach ($selectable as $sheet) {
            if ($sheet['rows'] > 0 && $sheet['columns'] > 0) {
                return $sheet['name'];
            }
        }

        return $selectable[0]['name'] ?? null;
    }

    public function select(?string $sheet): self
    {
        $name = $sheet ?? $this->defaultSheet();

        if ($name === null || ! array_any($this->selectableSheets(), static fn (array $candidate): bool => $candidate['name'] === $name)) {
            throw new ImportRunException('sheet_unavailable');
        }

        $this->sheet = $name;

        return $this;
    }

    public function assertWithinLimits(): void
    {
        foreach ($this->selectableSheets() as $sheet) {
            if ($this->sheet === null || $sheet['name'] === $this->sheet) {
                self::assertSheetWithinLimits($sheet);
            }
        }
    }

    /**
     * @param  array{name: string, rows: int, columns: int}  $sheet
     */
    public static function assertSheetWithinLimits(array $sheet): void
    {
        if ($sheet['columns'] > (int) config('import.max_columns')) {
            throw new ImportRunException('too_many_columns');
        }

        if ($sheet['rows'] > (int) config('import.max_rows') + 20) {
            throw new ImportRunException('too_many_rows');
        }

        if ((int) config('import.max_cells', 5000000) < $sheet['rows'] * $sheet['columns']) {
            throw new ImportRunException('too_many_cells');
        }
    }

    /**
     * @return Generator<int, SourceRow>
     */
    public function read(string $encoding, string $delimiter): Generator
    {
        $this->guard();

        $sheet = $this->sheet ?? throw new ImportRunException('sheet_unavailable');
        $info = array_find($this->sheets(), static fn (array $candidate): bool => $candidate['name'] === $sheet);

        if ($info === null || ! $info['visible']) {
            throw new ImportRunException('sheet_unavailable');
        }

        $this->assertWithinLimits();

        $maxColumns = max(1, (int) config('import.max_columns'));
        $window = max(100, intdiv((int) config('import.spreadsheet.window_cells', 100000), max(1, $info['columns'])));
        $deadline = microtime(true) + (float) config('import.spreadsheet.max_seconds', 300);
        $memoryBaseline = memory_get_usage(true);
        $totalRows = $info['rows'];

        for ($start = 1; $start <= $totalRows; $start += $window) {
            $this->guardResources($deadline, $memoryBaseline);
            $end = min($totalRows, $start + $window - 1);

            yield from $this->window($sheet, $start, $end, $maxColumns);
        }
    }

    /**
     * @return Generator<int, SourceRow>
     */
    private function window(string $sheet, int $start, int $end, int $maxColumns): Generator
    {
        $reader = $this->reader();
        $reader->setLoadSheetsOnly([$sheet]);
        $reader->setReadFilter(new class($start, $end, $maxColumns) implements IReadFilter
        {
            public function __construct(private readonly int $start, private readonly int $end, private readonly int $columns) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->start && $row <= $this->end && Coordinate::columnIndexFromString($columnAddress) <= $this->columns;
            }
        });

        try {
            $workbook = $reader->load($this->path);
            $date1904 = $workbook->getExcelCalendar() === Date::CALENDAR_MAC_1904;
            Date::setExcelCalendar(Date::CALENDAR_WINDOWS_1900);
            $worksheet = $workbook->getSheetByName($sheet) ?? $workbook->getSheet(0);
            $rows = [];

            foreach ($worksheet->getRowIterator($start, $end) as $row) {
                $iterator = $row->getCellIterator();
                $iterator->setIterateOnlyExistingCells(true);
                $cells = [];
                $numeric = [];
                $formulas = [];
                $last = -1;

                foreach ($iterator as $cell) {
                    $index = Coordinate::columnIndexFromString($cell->getColumn()) - 1;
                    [$text, $isNumeric, $isFormula] = $this->value($cell);

                    if ($text === '' && ! $isFormula) {
                        continue;
                    }

                    $cells[$index] = $text;
                    $isNumeric && $numeric[] = $index;
                    $isFormula && $formulas[] = $index;
                    $last = max($last, $index);
                }

                if ($last < 0) {
                    continue;
                }

                $filled = [];

                for ($index = 0; $index <= $last; $index++) {
                    $filled[] = $cells[$index] ?? '';
                }

                $rows[$row->getRowIndex()] = new SourceRow($filled, $numeric, $formulas, $date1904);
            }

            $workbook->disconnectWorksheets();
            unset($workbook, $worksheet);
        } catch (Throwable $exception) {
            throw $this->translate($exception);
        }

        yield from $rows;
    }

    /**
     * @return array{0: string, 1: bool, 2: bool}
     */
    private function value(Cell $cell): array
    {
        $formula = $cell->isFormula();
        $raw = $formula ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($raw instanceof RichText) {
            $raw = $raw->getPlainText();
        }

        if ($raw === null) {
            return ['', false, $formula];
        }

        if (is_bool($raw)) {
            return [$raw ? 'TRUE' : 'FALSE', false, $formula];
        }

        $type = $cell->getDataType();

        if (! $formula && $type === DataType::TYPE_ERROR) {
            return ['', false, false];
        }

        if (is_int($raw) || is_float($raw)) {
            return [self::number($raw), true, $formula];
        }

        $text = (string) $raw;

        if ($formula && str_starts_with($text, '#')) {
            return ['', false, true];
        }

        return [$text, false, $formula];
    }

    public static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (! is_finite($value)) {
            return '';
        }

        if (floor($value) === $value && abs($value) < 1.0e15) {
            return sprintf('%d', $value);
        }

        $text = sprintf('%.15G', $value);

        if (! str_contains($text, 'E')) {
            return $text;
        }

        $plain = number_format($value, abs($value) >= 1 ? 0 : 15, '.', '');

        return str_contains($plain, '.') ? rtrim(rtrim($plain, '0'), '.') : $plain;
    }

    private function guardResources(float $deadline, int $memoryBaseline): void
    {
        if (microtime(true) > $deadline) {
            throw new ImportRunException('spreadsheet_timeout');
        }

        if (memory_get_usage(true) - $memoryBaseline > (int) config('import.spreadsheet.max_memory_bytes', 192 * 1048576)) {
            throw new ImportRunException('spreadsheet_too_large');
        }
    }

    private function reader(): Xls|Xlsx
    {
        $reader = $this->format === self::XLS ? new Xls : new Xlsx;
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);

        return $reader;
    }

    private function translate(Throwable $exception): ImportRunException
    {
        if ($exception instanceof ImportRunException) {
            return $exception;
        }

        if ($exception instanceof ReaderException && stripos($exception->getMessage(), 'encrypt') !== false) {
            return new ImportRunException('encrypted_file');
        }

        return new ImportRunException('file_unreadable');
    }
}
