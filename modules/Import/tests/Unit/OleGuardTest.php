<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use FountainTrade\Import\Reading\OleGuard;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OleGuardTest extends TestCase
{
    use BuildsWorkbooks;

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    private static function word(int $value): string
    {
        return pack('V', $value & 0xFFFFFFFF);
    }

    /**
     * @param  array<int, int>  $values
     */
    private static function table(array $values): string
    {
        $table = '';

        for ($index = 0; $index < 128; $index++) {
            $table .= self::word($values[$index] ?? -1);
        }

        return $table;
    }

    /**
     * @param  array{type: int<0, 255>, start: int, size: int}  $entry
     */
    private static function entry(array $entry): string
    {
        return str_repeat("\0", 0x42).chr($entry['type']).str_repeat("\0", 0x74 - 0x43).self::word($entry['start']).self::word($entry['size']).str_repeat("\0", 128 - 0x7C);
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<int, int>  $fat
     * @param  list<array{type: int<0, 255>, start: int, size: int}>  $entries
     * @param  array<int, string>  $sectors
     */
    private function ole(array $header = [], array $fat = [], array $entries = [], array $sectors = [], int $count = 3): string
    {
        $h = array_replace(['fatCount' => 1, 'directory' => 1, 'miniFat' => -2, 'difat' => -2, 'difatCount' => 0, 'fatIds' => [0]], $header);

        $head = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 16).pack('v', 0x3E).pack('v', 3).pack('v', 0xFFFE).pack('v', 9).pack('v', 6).str_repeat("\0", 6);
        $head .= self::word(0).self::word($h['fatCount']).self::word($h['directory']).self::word(0).self::word(4096).self::word($h['miniFat']).self::word($h['miniFat'] === -2 ? 0 : 1).self::word($h['difat']).self::word($h['difatCount']);

        for ($index = 0; $index < 109; $index++) {
            $head .= self::word($h['fatIds'][$index] ?? -1);
        }

        $directory = self::entry(['type' => 5, 'start' => -2, 'size' => 0]);

        foreach (array_slice($entries, 0, 3) as $entry) {
            $directory .= self::entry($entry);
        }

        $body = [0 => self::table(array_replace([0 => -3, 1 => -2, 2 => -2], $fat)), 1 => str_pad($directory, 512, "\0")];

        for ($index = 2; $index < $count; $index++) {
            $body[$index] = str_repeat("\0", 512);
        }

        foreach ($sectors as $index => $content) {
            $body[$index] = str_pad($content, 512, "\0");
        }

        ksort($body);

        return $head.implode('', $body);
    }

    private function assertRefused(string $bytes): void
    {
        try {
            OleGuard::assertSane($this->writeTemporary($bytes));
        } catch (ImportRunException $exception) {
            $this->assertSame('file_unreadable', $exception->codeName);

            return;
        }

        $this->fail('The compound file was not refused.');
    }

    private function assertAccepted(string $bytes): void
    {
        OleGuard::assertSane($this->writeTemporary($bytes));
        $this->addToAssertionCount(1);
    }

    private static function difatSector(int $next, int $ids = 127): string
    {
        $sector = '';

        for ($index = 0; $index < 127; $index++) {
            $sector .= self::word($index < $ids ? 0 : -1);
        }

        return $sector.self::word($next);
    }

    public function test_a_minimal_well_formed_file_is_accepted(): void
    {
        $this->assertAccepted($this->ole());
    }

    public function test_a_cyclic_fat_chain_is_refused(): void
    {
        $this->assertRefused($this->ole(fat: [1 => 2, 2 => 1]));
        $this->assertRefused($this->ole(fat: [1 => 1]));
    }

    public function test_a_stream_chain_pointing_outside_the_file_is_refused(): void
    {
        $this->assertRefused($this->ole(fat: [1 => 999]));
        $this->assertRefused($this->ole(entries: [['type' => 2, 'start' => 7, 'size' => 5000]]));
        $this->assertRefused($this->ole(entries: [['type' => 2, 'start' => 2, 'size' => 90000]]));
    }

    public function test_a_cyclic_difat_chain_is_refused_and_the_acyclic_twin_is_accepted(): void
    {
        $ids = array_fill(0, 109, 0);
        $cyclic = $this->ole(['fatCount' => 300, 'difat' => 2, 'difatCount' => 1, 'fatIds' => $ids], sectors: [2 => self::difatSector(2)], count: 301);
        $acyclic = $this->ole(['fatCount' => 236, 'difat' => 2, 'difatCount' => 1, 'fatIds' => $ids], sectors: [2 => self::difatSector(-2)], count: 301);

        $this->assertRefused($cyclic);
        $this->assertAccepted($acyclic);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function lyingCounts(): iterable
    {
        yield 'no FAT sector declared' => [['fatCount' => 0], 3];
        yield 'FAT count larger than the file' => [['fatCount' => 50], 3];
        yield 'FAT count larger than the ids the DIFAT can supply' => [['fatCount' => 200, 'difat' => -2, 'difatCount' => 1, 'fatIds' => array_fill(0, 109, 0)], 301];
        yield 'large FAT count without any DIFAT' => [['fatCount' => 200, 'difat' => -2, 'difatCount' => 0, 'fatIds' => array_fill(0, 109, 0)], 301];
        yield 'DIFAT count larger than the file' => [['fatCount' => 1, 'difat' => 2, 'difatCount' => 5000], 3];
        yield 'DIFAT start without a DIFAT count' => [['fatCount' => 300, 'difat' => 2, 'difatCount' => 0, 'fatIds' => array_fill(0, 109, 0)], 301];
        yield 'DIFAT start outside the file' => [['fatCount' => 300, 'difat' => 900, 'difatCount' => 1, 'fatIds' => array_fill(0, 109, 0)], 301];
        yield 'FAT id outside the file' => [['fatCount' => 1, 'fatIds' => [77]], 3];
    }

    /**
     * @param  array<string, mixed>  $header
     */
    #[DataProvider('lyingCounts')]
    public function test_declared_fat_and_difat_counts_that_do_not_match_the_file_are_refused(array $header, int $count): void
    {
        $this->assertRefused($this->ole($header, sectors: [2 => self::difatSector(-2)], count: $count));
    }

    public function test_a_difat_chain_longer_than_its_declared_count_is_refused(): void
    {
        $ids = array_fill(0, 109, 0);
        $bytes = $this->ole(['fatCount' => 400, 'difat' => 2, 'difatCount' => 1, 'fatIds' => $ids], sectors: [2 => self::difatSector(3), 3 => self::difatSector(4), 4 => self::difatSector(-2)], count: 401);

        $this->assertRefused($bytes);
    }

    public function test_the_mini_stream_chain_is_bounded(): void
    {
        $stream = [['type' => 2, 'start' => 0, 'size' => 100]];
        $header = ['miniFat' => 2];

        $this->assertAccepted($this->ole($header, entries: $stream, sectors: [2 => self::table([0 => 1, 1 => -2])]));
        $this->assertRefused($this->ole($header, entries: $stream, sectors: [2 => self::table([0 => 1, 1 => 0])]));
        $this->assertRefused($this->ole($header, entries: $stream, sectors: [2 => self::table([0 => 0])]));
        $this->assertRefused($this->ole($header, entries: $stream, sectors: [2 => self::table([0 => 200])]));
        $this->assertRefused($this->ole($header, entries: [['type' => 2, 'start' => 5000, 'size' => 100]], sectors: [2 => self::table([])]));
    }

    public function test_the_mini_chain_is_capped_by_the_size_of_the_file_not_only_by_its_own_table(): void
    {
        $this->assertRefused($this->ole(['miniFat' => 2], entries: [['type' => 2, 'start' => 0, 'size' => 100]], sectors: [2 => self::table([0 => 30, 30 => -2])]));
    }

    public function test_a_mini_fat_start_outside_the_file_is_refused(): void
    {
        $this->assertRefused($this->ole(['miniFat' => 900]));
    }
}
