<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Reading\EncodingDetector;
use FountainTrade\Import\Support\CsvCell;
use FountainTrade\Import\Support\ImportRunException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvReadingTest extends TestCase
{
    /**
     * @return resource
     */
    private function stream(string $content)
    {
        $stream = fopen('php://temp', 'w+b');
        $this->assertNotFalse($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    public function test_the_encoding_is_detected_from_bom_and_content(): void
    {
        $this->assertSame(EncodingDetector::UTF8, EncodingDetector::detect($this->stream("\xEF\xBB\xBFname\n")));
        $this->assertSame(EncodingDetector::UTF16_LE, EncodingDetector::detect($this->stream("\xFF\xFEn\0")));
        $this->assertSame(EncodingDetector::UTF8, EncodingDetector::detect($this->stream("Név;Város\nKovács;Győr\n")));
        $this->assertSame(EncodingDetector::UTF8, EncodingDetector::detect($this->stream("name;city\nAnna;Pecs\n")));
        $this->assertSame(EncodingDetector::WINDOWS_1250, EncodingDetector::detect($this->stream("N\xE9v;V\xE1ros\nKov\xE1cs;Gy\xF5r\n")));
    }

    public function test_a_windows_1250_file_is_decoded_to_utf8_rows(): void
    {
        $file = CsvFile::copyOf($this->stream("N\xE9v;V\xE1ros\nKov\xE1cs;Gy\xF5r\n"));
        $encoding = $file->detectEncoding();
        $delimiter = $file->detectDelimiter($encoding);
        $rows = iterator_to_array($file->rows($encoding, $delimiter));
        $file->close();

        $this->assertSame(EncodingDetector::WINDOWS_1250, $encoding);
        $this->assertSame(';', $delimiter);
        $this->assertSame([1 => ['Név', 'Város'], 2 => ['Kovács', 'Győr']], $rows);
    }

    public function test_an_undefined_byte_in_a_single_byte_encoding_is_refused_instead_of_dropped(): void
    {
        $file = CsvFile::copyOf($this->stream("Name;City\nKov\xE1cs;Gy\x81r\n"));

        try {
            $this->expectException(ImportRunException::class);
            $this->expectExceptionMessage('encoding_unreadable');
            iterator_to_array($file->rows(EncodingDetector::WINDOWS_1250, ';'));
        } finally {
            $file->close();
        }
    }

    public function test_the_delimiter_is_detected_outside_quoted_cells(): void
    {
        $file = CsvFile::copyOf($this->stream("\"a;b\",c,d\n1,2,3\n"));
        $this->assertSame(',', $file->detectDelimiter($file->detectEncoding()));
        $file->close();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cells(): iterable
    {
        yield 'equals' => ['=SUM(A1)', "'=SUM(A1)"];
        yield 'plus' => ['+36301234567', "'+36301234567"];
        yield 'minus' => ['-1', "'-1"];
        yield 'at' => ['@cmd', "'@cmd"];
        yield 'tab' => ["\tx", "'\tx"];
        yield 'plain' => ['Kovács', 'Kovács'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('cells')]
    public function test_formula_characters_are_neutralized(string $value, string $expected): void
    {
        $this->assertSame($expected, CsvCell::neutralize($value));
    }
}
