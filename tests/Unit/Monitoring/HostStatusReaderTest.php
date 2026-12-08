<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\HostStatusReader;
use PHPUnit\Framework\TestCase;

final class HostStatusReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/ft-host-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);

        parent::tearDown();
    }

    public function test_a_missing_file_means_no_status(): void
    {
        $status = (new HostStatusReader($this->directory))->read();

        $this->assertFalse($status['available']);
        $this->assertSame([], $status['checks']);
    }

    public function test_a_fresh_status_is_read_with_its_checks(): void
    {
        $this->publish(gmdate('Y-m-d\TH:i:s\Z'), [
            'backup' => ['status' => 'ok', 'message' => 'last successful full backup 2 hours ago'],
            'disk' => ['status' => 'warn', 'message' => '81% used'],
        ]);

        $status = (new HostStatusReader($this->directory))->read();

        $this->assertTrue($status['available']);
        $this->assertFalse($status['stale']);
        $this->assertSame('warn', $status['overall']);
        $this->assertSame('ok', $status['checks']['backup']['status']);
        $this->assertSame('81% used', $status['checks']['disk']['message']);
    }

    public function test_an_old_status_is_marked_stale(): void
    {
        $this->publish(gmdate('Y-m-d\TH:i:s\Z', time() - 3600), []);

        $this->assertTrue((new HostStatusReader($this->directory))->read()['stale']);
    }

    public function test_a_symlinked_status_file_is_not_followed(): void
    {
        $target = sys_get_temp_dir().'/ft-host-target-'.bin2hex(random_bytes(6)).'.json';
        file_put_contents($target, json_encode(['schema' => 1, 'updated_at' => gmdate('Y-m-d\TH:i:s\Z'), 'checks' => []]));

        try {
            if (! @symlink($target, $this->directory.'/monitor.json')) {
                $this->markTestSkipped('symlinks are not available');
            }

            $this->assertFalse((new HostStatusReader($this->directory))->read()['available']);
        } finally {
            unlink($target);
        }
    }

    public function test_an_oversized_status_file_is_ignored(): void
    {
        file_put_contents($this->directory.'/monitor.json', json_encode([
            'schema' => 1,
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'checks' => ['padding' => ['status' => 'ok', 'message' => str_repeat('x', 70000)]],
        ]));

        $this->assertFalse((new HostStatusReader($this->directory))->read()['available']);
    }

    public function test_a_status_file_just_under_the_limit_is_read(): void
    {
        $payload = json_encode([
            'schema' => 1,
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'checks' => [],
            'padding' => '',
        ]);
        $padding = str_repeat('x', 65536 - strlen((string) $payload));
        file_put_contents($this->directory.'/monitor.json', str_replace('"padding":""', '"padding":"'.$padding.'"', (string) $payload));

        $this->assertLessThanOrEqual(65536, filesize($this->directory.'/monitor.json'));
        $this->assertTrue((new HostStatusReader($this->directory))->read()['available']);
    }

    public function test_unknown_statuses_and_malformed_files_are_ignored(): void
    {
        $this->publish(gmdate('Y-m-d\TH:i:s\Z'), [
            'good' => ['status' => 'ok', 'message' => 'fine'],
            'bad' => ['status' => 'exploded', 'message' => 'no'],
        ]);

        $this->assertSame(['good'], array_keys((new HostStatusReader($this->directory))->read()['checks']));

        file_put_contents($this->directory.'/monitor.json', '{not json');

        $this->assertFalse((new HostStatusReader($this->directory))->read()['available']);

        file_put_contents($this->directory.'/monitor.json', json_encode(['schema' => 2, 'updated_at' => 'x', 'checks' => []]));

        $this->assertFalse((new HostStatusReader($this->directory))->read()['available']);
    }

    /**
     * @param  array<string, array{status: string, message: string}>  $checks
     */
    private function publish(string $updatedAt, array $checks): void
    {
        file_put_contents($this->directory.'/monitor.json', json_encode([
            'schema' => 1,
            'updated_at' => $updatedAt,
            'interval_seconds' => 60,
            'overall' => 'warn',
            'checks' => $checks,
        ]));
    }
}
