<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Import\Reading\ArchiveGuard;
use FountainTrade\Import\Reading\FileSniffer;
use FountainTrade\Import\Reading\SpreadsheetFile;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

final class SpreadsheetSecurityTest extends TestCase
{
    use BuildsWorkbooks;

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    private function assertRefused(string $code, callable $callback): void
    {
        try {
            $callback();
        } catch (ImportRunException $exception) {
            $this->assertSame($code, $exception->codeName);

            return;
        }

        $this->fail('Expected '.$code.' but nothing was refused.');
    }

    private function readAll(string $bytes, string $format): void
    {
        $file = SpreadsheetFile::ofPath($this->writeTemporary($bytes), $format);
        iterator_to_array($file->guard()->select(null)->read('UTF-8', ';'));
    }

    public function test_the_sniffer_classifies_workbooks_by_content(): void
    {
        $this->assertSame(FileSniffer::WORKBOOK_XLSX, FileSniffer::workbook($this->writeTemporary($this->workbookBytes(['S' => [['a']]], 'xlsx'))));
        $this->assertSame(FileSniffer::WORKBOOK_XLS, FileSniffer::workbook($this->writeTemporary($this->workbookBytes(['S' => [['a']]], 'xls'))));
        $this->assertSame(FileSniffer::WORKBOOK_OTHER, FileSniffer::workbook($this->writeTemporary($this->zipBytes(['word/document.xml' => '<x/>', '[Content_Types].xml' => '<x/>']))));
        $this->assertSame(FileSniffer::WORKBOOK_OTHER, FileSniffer::workbook($this->writeTemporary("PK\x03\x04garbage")));
        $this->assertSame(FileSniffer::WORKBOOK_OTHER, FileSniffer::workbook($this->writeTemporary("name;email\nAnna;a@example.com\n")));
    }

    public function test_a_macro_enabled_package_is_recognised_by_its_parts_and_its_content_type(): void
    {
        $package = $this->minimalPackage('');

        $withBinary = $this->zipBytes([...$package, 'xl/vbaProject.bin' => 'macro']);
        $withContentType = $this->zipBytes([...$package, '[Content_Types].xml' => str_replace('sheet.main+xml', 'sheet.macroEnabled.main+xml', $package['[Content_Types].xml'])]);

        $this->assertSame(FileSniffer::WORKBOOK_MACRO, FileSniffer::workbook($this->writeTemporary($withBinary)));
        $this->assertSame(FileSniffer::WORKBOOK_MACRO, FileSniffer::workbook($this->writeTemporary($withContentType)));
    }

    public function test_a_password_protected_workbook_is_recognised_in_both_containers(): void
    {
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 512).implode("\0", str_split('EncryptedPackage'))."\0".str_repeat("\0", 256);
        $this->assertSame(FileSniffer::WORKBOOK_ENCRYPTED, FileSniffer::workbook($this->writeTemporary($ole)));

        $encryptedZip = $this->zipBytes(['[Content_Types].xml' => '<x/>', 'xl/workbook.xml' => '<x/>'], static function (ZipArchive $zip): void {
            $zip->setEncryptionName('xl/workbook.xml', ZipArchive::EM_AES_256, 'secret');
        });

        $this->assertSame(FileSniffer::WORKBOOK_ENCRYPTED, FileSniffer::workbook($this->writeTemporary($encryptedZip)));
        $this->assertRefused('encrypted_file', fn () => ArchiveGuard::assertSafe($this->writeTemporary($encryptedZip)));
    }

    public function test_a_zip_bomb_is_refused_by_the_compression_ratio_before_anything_is_parsed(): void
    {
        $bomb = $this->zipBytes(['xl/worksheets/sheet1.xml' => str_repeat('0', 8 * 1048576)]);

        $this->assertRefused('archive_unsafe', fn () => ArchiveGuard::assertSafe($this->writeTemporary($bomb)));
        $this->assertRefused('archive_unsafe', fn () => $this->readAll($bomb, 'xlsx'));
    }

    public function test_a_passed_guard_verdict_is_cached_by_its_key_and_a_refusal_is_not(): void
    {
        $key = 'import:archive-verdict:test:'.bin2hex(random_bytes(6));
        $good = $this->workbookBytes(['S' => $this->axelRows(3)]);
        $bomb = $this->zipBytes(['xl/worksheets/sheet1.xml' => str_repeat('0', 8 * 1048576)]);

        $this->assertFalse(Cache::has($key));
        SpreadsheetFile::ofPath($this->writeTemporary($good), 'xlsx')->guard($key);
        $this->assertTrue(Cache::has($key));

        SpreadsheetFile::ofPath($this->writeTemporary($bomb), 'xlsx')->guard($key);

        $this->assertRefused('archive_unsafe', fn () => SpreadsheetFile::ofPath($this->writeTemporary($bomb), 'xlsx')->guard($key.'-other'));
        $this->assertFalse(Cache::has($key.'-other'));
        $this->assertRefused('archive_unsafe', fn () => SpreadsheetFile::ofPath($this->writeTemporary($bomb), 'xlsx')->guard());
    }

    public function test_entry_and_total_size_limits_are_enforced(): void
    {
        $bytes = $this->zipBytes(['a.xml' => random_bytes(40000), 'b.xml' => random_bytes(40000)]);

        config(['import.archive.max_entry_bytes' => 30000]);
        $this->assertRefused('archive_unsafe', fn () => ArchiveGuard::assertSafe($this->writeTemporary($bytes)));

        config(['import.archive.max_entry_bytes' => 64000, 'import.archive.max_total_bytes' => 70000]);
        $this->assertRefused('archive_unsafe', fn () => ArchiveGuard::assertSafe($this->writeTemporary($bytes)));
    }

    public function test_too_many_entries_and_unsafe_names_are_refused(): void
    {
        $many = [];

        for ($index = 0; $index < 12; $index++) {
            $many['p'.$index.'.xml'] = '<x/>';
        }

        config(['import.archive.max_entries' => 10]);
        $this->assertRefused('archive_unsafe', fn () => ArchiveGuard::assertSafe($this->writeTemporary($this->zipBytes($many))));
        config(['import.archive.max_entries' => 200]);

        foreach (['../evil.xml', 'xl/../../evil.xml', '/abs.xml', 'C:evil.xml'] as $name) {
            $this->assertRefused('archive_unsafe', fn () => ArchiveGuard::assertSafe($this->writeTemporary($this->zipBytes([$name => '<x/>']))));
        }
    }

    public function test_a_truncated_or_garbled_archive_is_unreadable(): void
    {
        $valid = $this->workbookBytes(['S' => $this->axelRows(20)]);

        $this->assertRefused('file_unreadable', fn () => $this->readAll(substr($valid, 0, (int) (strlen($valid) / 2)), 'xlsx'));
        $this->assertRefused('file_unreadable', fn () => $this->readAll("PK\x03\x04".random_bytes(400), 'xlsx'));
    }

    public function test_a_truncated_binary_workbook_is_unreadable(): void
    {
        $valid = $this->workbookBytes(['S' => $this->axelRows(20)], 'xls');

        $this->assertRefused('file_unreadable', fn () => $this->readAll(substr($valid, 0, 700), 'xls'));
        $this->assertRefused('file_unreadable', fn () => $this->readAll("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".random_bytes(2000), 'xls'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function doctypes(): iterable
    {
        yield 'external file entity' => ['<!DOCTYPE x [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'];
        yield 'external http entity' => ['<!DOCTYPE x [<!ENTITY xxe SYSTEM "http://127.0.0.1:9/xxe">]>'];
        yield 'parameter entity' => ['<!DOCTYPE x [<!ENTITY % p SYSTEM "http://127.0.0.1:9/p.dtd"> %p;]>'];
        yield 'billion laughs' => ['<!DOCTYPE lolz [<!ENTITY lol "lol"><!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;"><!ENTITY lol3 "&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;"><!ENTITY lol4 "&lol3;&lol3;&lol3;&lol3;&lol3;&lol3;&lol3;&lol3;&lol3;&lol3;">]>'];
    }

    #[DataProvider('doctypes')]
    public function test_entity_declarations_in_the_workbook_part_are_refused_and_nothing_is_fetched(string $doctype): void
    {
        $this->assertRefused('file_unreadable', fn () => $this->readAll($this->zipBytes($this->minimalPackage($doctype)), 'xlsx'));
    }

    #[DataProvider('doctypes')]
    public function test_entity_declarations_in_the_sheet_part_are_refused_and_nothing_is_fetched(string $doctype): void
    {
        $package = $this->minimalPackage('');
        $package['xl/worksheets/sheet1.xml'] = str_replace('<worksheet', $doctype.'<worksheet', $package['xl/worksheets/sheet1.xml']);
        $package['xl/worksheets/sheet1.xml'] = str_replace('<t>x</t>', '<t>&xxe;&lol4;</t>', $package['xl/worksheets/sheet1.xml']);

        $this->assertRefused('file_unreadable', fn () => $this->readAll($this->zipBytes($package), 'xlsx'));
    }

    public function test_a_local_file_referenced_by_an_entity_is_never_read_into_a_cell(): void
    {
        $secret = $this->writeTemporary('TOP-SECRET-MARKER');
        $package = $this->minimalPackage('');
        $package['xl/worksheets/sheet1.xml'] = str_replace('<worksheet', '<!DOCTYPE x [<!ENTITY xxe SYSTEM "file://'.$secret.'">]><worksheet', $package['xl/worksheets/sheet1.xml']);
        $package['xl/worksheets/sheet1.xml'] = str_replace('<t>x</t>', '<t>&xxe;</t>', $package['xl/worksheets/sheet1.xml']);

        $leaked = null;

        try {
            $file = SpreadsheetFile::ofPath($this->writeTemporary($this->zipBytes($package)), 'xlsx');
            $leaked = json_encode(array_map(static fn ($row) => $row->cells, iterator_to_array($file->guard()->select(null)->read('UTF-8', ';'))));
        } catch (ImportRunException) {
        }

        $this->assertStringNotContainsString('TOP-SECRET-MARKER', (string) $leaked);
        $this->assertNull($leaked);
    }

    public function test_deterministic_corruption_never_escapes_as_an_unexpected_failure(): void
    {
        mt_srand(20261206);

        foreach (['xlsx', 'xls'] as $format) {
            $valid = $this->workbookBytes(['Munka1' => [], 'Munka2' => $this->axelRows(30)], $format);

            for ($round = 0; $round < 25; $round++) {
                $bytes = $valid;

                for ($flip = 0; $flip < 12; $flip++) {
                    $bytes[mt_rand(0, strlen($bytes) - 1)] = chr(mt_rand(0, 255));
                }

                try {
                    $this->readAll($bytes, $format);
                } catch (ImportRunException) {
                }
            }
        }

        $this->addToAssertionCount(1);
    }
}
