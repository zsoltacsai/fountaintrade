<?php

declare(strict_types=1);

namespace LoadTest\Console;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use LoadTest\Data\DataGenerator;

final class DatabaseSizeCommand extends Command
{
    protected $signature = 'loadtest:size';

    protected $description = 'Show row counts and on-disk size of the load-test tables';

    public function handle(ConnectionInterface $db): int
    {
        $rows = [];
        $totalData = 0;
        $totalIndex = 0;

        foreach (DataGenerator::TABLES as $table) {
            $count = (int) $db->table($table)->count();
            $status = (array) $db->selectOne(
                'SELECT data_length, index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table],
            );
            $data = (int) ($status['data_length'] ?? 0);
            $index = (int) ($status['index_length'] ?? 0);
            $totalData += $data;
            $totalIndex += $index;
            $rows[] = [$table, number_format($count), $this->megabytes($data), $this->megabytes($index), $this->megabytes($data + $index)];
        }

        $rows[] = ['total', '', $this->megabytes($totalData), $this->megabytes($totalIndex), $this->megabytes($totalData + $totalIndex)];

        $this->table(['table', 'rows', 'data MiB', 'index MiB', 'total MiB'], $rows);

        return self::SUCCESS;
    }

    private function megabytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 1);
    }
}
