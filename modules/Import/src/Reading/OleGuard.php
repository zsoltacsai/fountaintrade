<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use FountainTrade\Import\Support\ImportRunException;

final class OleGuard
{
    private const int SECTOR = 512;

    private const int MINI_THRESHOLD = 4096;

    private const int END_OF_CHAIN = -2;

    public static function assertSane(string $path): void
    {
        $data = @file_get_contents($path);

        if ($data === false || strlen($data) < 3 * self::SECTOR) {
            throw new ImportRunException('file_unreadable');
        }

        $total = intdiv(strlen($data) - self::SECTOR + self::SECTOR - 1, self::SECTOR);
        $header = self::header($data, $total);
        $fat = self::fatTable($data, $header, $total);
        $fatEntries = intdiv(strlen($fat), 4);

        $directory = self::chain($header['directory'], $fat, $fatEntries, $total);
        $entries = self::directoryEntries($data, $directory);

        $miniFat = '';

        if ($header['miniFat'] !== self::END_OF_CHAIN) {
            foreach (self::chain($header['miniFat'], $fat, $fatEntries, $total) as $sector) {
                $miniFat .= self::sector($data, $sector);
            }
        }

        $miniLimit = min(intdiv(strlen($miniFat), 4), $total * 8);

        foreach ($entries as $entry) {
            if (! in_array($entry['type'], [2, 5], true) || $entry['size'] === 0) {
                continue;
            }

            if ($entry['type'] === 2 && $entry['size'] < self::MINI_THRESHOLD) {
                self::miniChain($entry['start'], $miniFat, $miniLimit);

                continue;
            }

            if ($entry['size'] > $total * self::SECTOR) {
                throw new ImportRunException('file_unreadable');
            }

            self::chain($entry['start'], $fat, $fatEntries, $total);
        }
    }

    /**
     * @return array{directory: int, miniFat: int, difat: int, difatCount: int, fatCount: int}
     */
    private static function header(string $data, int $total): array
    {
        $fields = unpack('vsectorShift/vminiShift', $data, 0x1E);
        $counts = unpack('VfatCount/ldirectory', $data, 0x2C);
        $mini = unpack('lminiFat', $data, 0x3C);
        $difat = unpack('ldifat/VdifatCount', $data, 0x44);

        if ($fields === false || $counts === false || $mini === false || $difat === false) {
            throw new ImportRunException('file_unreadable');
        }

        $valid = $fields['sectorShift'] === 9
            && $fields['miniShift'] === 6
            && $counts['fatCount'] >= 1
            && $counts['fatCount'] <= $total
            && $counts['directory'] >= 0
            && $counts['directory'] < $total
            && ($mini['miniFat'] === self::END_OF_CHAIN || ($mini['miniFat'] >= 0 && $mini['miniFat'] < $total))
            && ($difat['difat'] === self::END_OF_CHAIN || ($difat['difat'] >= 0 && $difat['difat'] < $total))
            && $difat['difatCount'] <= $total
            && ($difat['difatCount'] > 0) === ($difat['difat'] !== self::END_OF_CHAIN || $counts['fatCount'] > 109);

        if (! $valid) {
            throw new ImportRunException('file_unreadable');
        }

        return ['directory' => $counts['directory'], 'miniFat' => $mini['miniFat'], 'difat' => $difat['difat'], 'difatCount' => $difat['difatCount'], 'fatCount' => $counts['fatCount']];
    }

    /**
     * @param  array{directory: int, miniFat: int, difat: int, difatCount: int, fatCount: int}  $header
     */
    private static function fatTable(string $data, array $header, int $total): string
    {
        $ids = [];

        for ($index = 0; $index < min(109, $header['fatCount']); $index++) {
            $ids[] = self::int32($data, 0x4C + $index * 4);
        }

        $next = $header['difat'];
        $visited = 0;

        while (count($ids) < $header['fatCount'] && $next !== self::END_OF_CHAIN) {
            if ($next < 0 || $next >= $total || ++$visited > $header['difatCount']) {
                throw new ImportRunException('file_unreadable');
            }

            for ($index = 0; $index < 127 && count($ids) < $header['fatCount']; $index++) {
                $ids[] = self::int32($data, ($next + 1) * self::SECTOR + $index * 4);
            }

            $next = self::int32($data, ($next + 1) * self::SECTOR + 127 * 4);
        }

        if (count($ids) !== $header['fatCount']) {
            throw new ImportRunException('file_unreadable');
        }

        $fat = '';

        foreach ($ids as $id) {
            if ($id < 0 || $id >= $total) {
                throw new ImportRunException('file_unreadable');
            }

            $fat .= self::sector($data, $id);
        }

        return $fat;
    }

    /**
     * @return list<int>
     */
    private static function chain(int $start, string $fat, int $fatEntries, int $total): array
    {
        $sectors = [];
        $seen = [];
        $block = $start;

        while ($block !== self::END_OF_CHAIN) {
            if ($block < 0 || $block >= $total || $block >= $fatEntries || isset($seen[$block])) {
                throw new ImportRunException('file_unreadable');
            }

            $seen[$block] = true;
            $sectors[] = $block;
            $block = self::int32($fat, $block * 4);
        }

        return $sectors;
    }

    private static function miniChain(int $start, string $miniFat, int $limit): void
    {
        $seen = [];
        $block = $start;

        while ($block !== self::END_OF_CHAIN) {
            if ($block < 0 || $block >= $limit || isset($seen[$block])) {
                throw new ImportRunException('file_unreadable');
            }

            $seen[$block] = true;
            $block = self::int32($miniFat, $block * 4);
        }
    }

    /**
     * @param  list<int>  $sectors
     * @return list<array{type: int, start: int, size: int}>
     */
    private static function directoryEntries(string $data, array $sectors): array
    {
        $directory = '';

        foreach ($sectors as $sector) {
            $directory .= self::sector($data, $sector);
        }

        $entries = [];

        for ($offset = 0; $offset + 128 <= strlen($directory); $offset += 128) {
            $entries[] = [
                'type' => ord($directory[$offset + 0x42]),
                'start' => self::int32($directory, $offset + 0x74),
                'size' => (int) (unpack('V', $directory, $offset + 0x78)[1] ?? 0),
            ];
        }

        return $entries;
    }

    private static function sector(string $data, int $sector): string
    {
        return substr($data, ($sector + 1) * self::SECTOR, self::SECTOR);
    }

    private static function int32(string $data, int $position): int
    {
        $unpacked = $position >= 0 && $position + 4 <= strlen($data) ? unpack('l', $data, $position) : false;

        if ($unpacked === false) {
            throw new ImportRunException('file_unreadable');
        }

        return $unpacked[1];
    }
}
