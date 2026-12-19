<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Reading\EncodingDetector;
use PHPUnit\Framework\TestCase;

final class EncodingDistinctionTest extends TestCase
{
    private const string HUNGARIAN_LETTERS = 'áéíóöőúüűÁÉÍÓÖŐÚÜŰ';

    private function encode(string $utf8, string $encoding): string
    {
        $bytes = iconv('UTF-8', $encoding, $utf8);
        $this->assertIsString($bytes);

        return $bytes;
    }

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

    /**
     * @return list<list<string>>
     */
    private function decoded(string $bytes): array
    {
        $file = CsvFile::copyOf($this->stream($bytes));
        $encoding = $file->detectEncoding();
        $rows = array_values(iterator_to_array($file->rows($encoding, $file->detectDelimiter($encoding))));
        $file->close();

        return $rows;
    }

    private function hungarianExport(): string
    {
        $lines = ['Cikkszám;Megnevezés;Készlet;Raktár;Megjegyzés'];

        foreach (['Árvíztűrő tükörfúrógép', 'Őszi körte ízű tea', 'Üveges Ügyfél Kft.', 'Ökölvívó kesztyű', 'Éjjeli őrszem lámpa', 'Úszó hőmérő'] as $index => $name) {
            $lines[] = 'K-'.($index + 1).';'.$name.';'.(10 + $index).';Főraktár;'.self::HUNGARIAN_LETTERS;
        }

        return implode("\r\n", $lines)."\r\n";
    }

    public function test_a_hungarian_only_file_is_the_same_bytes_in_both_single_byte_encodings_and_reads_correctly(): void
    {
        $text = $this->hungarianExport();
        $windows = $this->encode($text, 'Windows-1250');
        $iso = $this->encode($text, 'ISO-8859-2');

        $this->assertSame($windows, $iso);
        $this->assertNotSame($text, $windows);
        $this->assertSame(EncodingDetector::WINDOWS_1250, EncodingDetector::detect($this->stream($iso)));

        $rows = $this->decoded($iso);
        $this->assertSame(['Cikkszám', 'Megnevezés', 'Készlet', 'Raktár', 'Megjegyzés'], $rows[0]);
        $this->assertSame(['K-3', 'Üveges Ügyfél Kft.', '12', 'Főraktár', self::HUNGARIAN_LETTERS], $rows[3]);
        $this->assertSame($rows, $this->decoded($windows));
    }

    public function test_typographic_punctuation_marks_a_windows_1250_file(): void
    {
        $text = "Cikkszám;Megnevezés;Megjegyzés\r\nK-1;Őszi „körte” tea;ár – akciós €\r\n";
        $bytes = $this->encode($text, 'Windows-1250');

        $this->assertSame(1, preg_match('/[\x80-\x9F]/', $bytes));
        $this->assertSame(EncodingDetector::WINDOWS_1250, EncodingDetector::detect($this->stream($bytes)));
        $this->assertSame([['Cikkszám', 'Megnevezés', 'Megjegyzés'], ['K-1', 'Őszi „körte” tea', 'ár – akciós €']], $this->decoded($bytes));
    }

    public function test_a_file_with_letters_only_iso_8859_2_has_at_those_bytes_is_detected_as_iso_8859_2(): void
    {
        $text = "Cikkszám;Partner;Város\r\nK-1;Śląska Gépgyártó Kft.;Győr\r\nK-2;Źródło Árú Zrt.;Szőny\r\nK-3;Ąžuolas Bt.;Ózd\r\n";
        $bytes = $this->encode($text, 'ISO-8859-2');

        $this->assertSame(EncodingDetector::ISO_8859_2, EncodingDetector::detect($this->stream($bytes)));
        $this->assertSame('Śląska Gépgyártó Kft.', $this->decoded($bytes)[1][1]);
        $this->assertSame('Ąžuolas Bt.', $this->decoded($bytes)[3][1]);
    }

    public function test_the_same_text_in_windows_1250_is_not_mistaken_for_iso_8859_2(): void
    {
        $text = "Cikkszám;Partner;Város\r\nK-1;Śląska Gépgyártó Kft.;Győr\r\nK-2;Źródło Árú Zrt.;Szőny\r\n";
        $bytes = $this->encode($text, 'Windows-1250');

        $this->assertSame(EncodingDetector::WINDOWS_1250, EncodingDetector::detect($this->stream($bytes)));
        $this->assertSame('Śląska Gépgyártó Kft.', $this->decoded($bytes)[1][1]);
        $this->assertNotSame($this->encode($text, 'ISO-8859-2'), $bytes);
    }

    public function test_reading_with_the_wrong_single_byte_encoding_would_corrupt_the_text(): void
    {
        $iso = $this->encode('Śląska', 'ISO-8859-2');

        $this->assertNotSame('Śląska', iconv('Windows-1250', 'UTF-8', $iso));
        $this->assertSame('Śląska', iconv('ISO-8859-2', 'UTF-8', $iso));
    }

    public function test_the_same_text_as_utf8_and_utf8_with_bom_is_read_alike(): void
    {
        $text = $this->hungarianExport();

        $this->assertSame(EncodingDetector::UTF8, EncodingDetector::detect($this->stream($text)));
        $this->assertSame($this->decoded($text), $this->decoded("\xEF\xBB\xBF".$text));
        $this->assertSame($this->decoded($text), $this->decoded($this->encode($text, 'Windows-1250')));
    }
}
