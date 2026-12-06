<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls as XlsWriter;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use ZipArchive;

trait BuildsWorkbooks
{
    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function tearDownWorkbooks(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }

        $this->temporaryFiles = [];
    }

    /**
     * @param  array<string, list<list<mixed>>>  $sheets
     * @param  list<string>  $hidden
     */
    protected function workbookBytes(array $sheets, string $format = 'xlsx', array $hidden = [], bool $date1904 = false, bool $preCalculate = true): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        if ($date1904) {
            $spreadsheet->setExcelCalendar(Date::CALENDAR_MAC_1904);
        }

        foreach ($sheets as $name => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle((string) $name);

            foreach ($rows as $rowIndex => $row) {
                foreach ($row as $columnIndex => $value) {
                    $this->putCell($sheet, $columnIndex + 1, $rowIndex + 1, $value);
                }
            }

            if (in_array($name, $hidden, true)) {
                $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        $path = $this->temporaryPath($format);
        $writer = $format === 'xls' ? new XlsWriter($spreadsheet) : new XlsxWriter($spreadsheet);
        $writer->setPreCalculateFormulas($preCalculate);
        $writer->save($path);

        $spreadsheet->disconnectWorksheets();
        Date::setExcelCalendar(Date::CALENDAR_WINDOWS_1900);

        return (string) file_get_contents($path);
    }

    private function putCell(Worksheet $sheet, int $column, int $row, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        $cell = $sheet->getCell([$column, $row]);

        if (is_array($value) && isset($value['formula'])) {
            $cell->setValueExplicit((string) $value['formula'], DataType::TYPE_FORMULA);

            return;
        }

        if (is_bool($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_BOOL);
        } elseif (is_int($value) || is_float($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
        } else {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
        }
    }

    protected function temporaryPath(string $suffix = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ftwb');
        $this->assertNotFalse($path);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    protected function writeTemporary(string $bytes): string
    {
        $path = $this->temporaryPath('bin');
        file_put_contents($path, $bytes);

        return $path;
    }

    /**
     * @param  array<string, string>  $entries
     */
    protected function zipBytes(array $entries, ?callable $configure = null): string
    {
        $path = $this->temporaryPath('zip');
        @unlink($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        if ($configure !== null) {
            $configure($zip);
        }

        $zip->close();
        $this->temporaryFiles[] = $path;

        return (string) file_get_contents($path);
    }

    /**
     * @return list<list<mixed>>
     */
    protected function axelRows(int $count = 3): array
    {
        $rows = [['Megnevezés', 'Cikkszám', 'Csoport', 'Készlet', 'Mértékegység', 'Nettó Beszerzési ár', 'Beszerzési ár pénznem', 'Nettó Eladási ár', 'Bruttó Eladási ár', 'Eladási ár pénznem', 'Vonalkód', 'Egyéb']];

        for ($index = 1; $index <= $count; $index++) {
            $rows[] = [
                'Termék '.$index,
                $index % 2 === 0 ? null : 1000.0 + $index,
                'Csoport',
                10.0 + $index,
                'db',
                123.5 + $index,
                'HUF',
                200.0,
                254.0,
                'HUF',
                5997412751154.0 + $index,
                null,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    protected function minimalPackage(string $doctype): array
    {
        return [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0"?>'.$doctype.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>x</t></is></c></row></sheetData></worksheet>',
        ];
    }
}
