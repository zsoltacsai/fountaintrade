<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\PreflightSection;
use App\Preflight\Storage\AppFilesProbe;
use App\Preflight\Storage\Exposure;
use App\Preflight\Storage\ProbeOutcome;
use Illuminate\Contracts\Config\Repository;

final readonly class StorageSection implements PreflightSection
{
    private const array DISK_KEYS = [
        'filesystems.default' => 'FILESYSTEM_DISK',
        'catalog.images.disk' => 'APP_FILES_DISK (catalog images)',
        'import.disk' => 'APP_FILES_DISK (import files)',
        'invoicing.pdf.disk' => 'APP_FILES_DISK (invoice PDFs)',
    ];

    public function __construct(
        private AppFilesProbe $probe,
        private Repository $config,
    ) {}

    public function name(): string
    {
        return 'storage';
    }

    public function results(): array
    {
        $disks = [];

        foreach (self::DISK_KEYS as $key => $label) {
            $disks[$label] = (string) $this->config->get($key);
        }

        $results = [$this->driverCheck($disks), $this->consistencyCheck($disks)];
        $outcomes = [];

        foreach (array_unique($disks) as $disk) {
            if ($this->driver($disk) === 's3') {
                $outcomes[$disk] = $this->probe->run($disk);
            }
        }

        return [...$results, ...$this->probeChecks($outcomes)];
    }

    /**
     * @param  array<string, string>  $disks
     */
    private function driverCheck(array $disks): CheckResult
    {
        $wrong = array_keys(array_filter(
            $disks,
            fn (string $disk, string $label): bool => $label !== 'FILESYSTEM_DISK' && $this->driver($disk) !== 's3',
            ARRAY_FILTER_USE_BOTH,
        ));

        return CheckResult::when(
            $wrong === [],
            'app-files-disk',
            'The application files (catalog images, import files, invoice PDFs, exports) are on an S3-compatible disk.',
            'These settings do not point to an S3-compatible disk, so the files would be lost when the container is replaced: '.implode(', ', $wrong).'.',
        );
    }

    /**
     * @param  array<string, string>  $disks
     */
    private function consistencyCheck(array $disks): CheckResult
    {
        $distinct = array_unique($disks);

        return count($distinct) === 1
            ? CheckResult::ok('app-files-consistency', 'All application files use the same disk.')
            : CheckResult::warn('app-files-consistency', 'The application files are spread over more than one disk ('.implode(', ', $distinct).'): the migration and the backup cover one bucket.');
    }

    /**
     * @param  array<string, ProbeOutcome>  $outcomes
     * @return list<CheckResult>
     */
    private function probeChecks(array $outcomes): array
    {
        if ($outcomes === []) {
            return [];
        }

        $failures = [];
        $public = [];
        $unknown = [];

        foreach ($outcomes as $disk => $outcome) {
            if ($outcome->failure !== null) {
                $failures[] = "{$disk}: {$outcome->failure}";
            }

            if ($outcome->exposure === Exposure::Public) {
                $public[] = $disk;
            }

            if ($outcome->exposure === Exposure::Unknown) {
                $unknown[] = $disk;
            }
        }

        $results = [CheckResult::when(
            $failures === [],
            'app-files-roundtrip',
            'A probe object was written, read back with a matching sha256 and deleted on every application files disk.',
            'The write, read and delete probe failed: '.implode('; ', $failures).'.',
        )];

        if ($public !== []) {
            $results[] = CheckResult::fail('app-files-private', 'The bucket answers anonymous reads (object or listing): '.implode(', ', $public).'. Public read must be disabled.');
        } elseif ($unknown !== []) {
            $results[] = CheckResult::warn('app-files-private', 'Anonymous read access could not be verified ('.implode(', ', $unknown).'): check the bucket policy by hand.');
        } else {
            $results[] = CheckResult::ok('app-files-private', 'The bucket rejects anonymous reads of the probe object and of the listing.');
        }

        return $results;
    }

    private function driver(string $disk): ?string
    {
        $driver = $this->config->get("filesystems.disks.{$disk}.driver");

        return is_string($driver) ? $driver : null;
    }
}
