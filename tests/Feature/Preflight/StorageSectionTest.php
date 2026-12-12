<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Preflight\CheckResult;
use App\Preflight\Sections\StorageSection;
use App\Preflight\Storage\AppFilesProbe;
use App\Preflight\Storage\Exposure;
use App\Preflight\Storage\ProbeOutcome;
use Tests\TestCase;

final class StorageSectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 's3']);
    }

    /**
     * @return array<string, CheckResult>
     */
    private function sectionResults(ProbeOutcome $outcome): array
    {
        $this->app->instance(AppFilesProbe::class, new class($outcome) implements AppFilesProbe
        {
            public function __construct(private readonly ProbeOutcome $outcome) {}

            public function run(string $disk): ProbeOutcome
            {
                return $this->outcome;
            }
        });

        $results = [];

        foreach ($this->app->make(StorageSection::class)->results() as $result) {
            $results[$result->id] = $result;
        }

        return $results;
    }

    public function test_s3_disks_with_a_clean_probe_pass(): void
    {
        $results = $this->sectionResults(new ProbeOutcome(null, Exposure::Private));

        $this->assertSame(['app-files-disk', 'app-files-consistency', 'app-files-roundtrip', 'app-files-private'], array_keys($results));

        foreach ($results as $result) {
            $this->assertSame('ok', $result->status->value, $result->id);
        }
    }

    public function test_a_module_disk_that_is_not_s3_fails_and_names_the_setting(): void
    {
        config(['import.disk' => 'local']);

        $results = $this->sectionResults(new ProbeOutcome(null, Exposure::Private));

        $this->assertSame('fail', $results['app-files-disk']->status->value);
        $this->assertStringContainsString('import files', $results['app-files-disk']->message);
        $this->assertSame('warn', $results['app-files-consistency']->status->value);
    }

    public function test_application_files_that_fall_back_to_the_local_disk_fail_in_the_report(): void
    {
        config(['catalog.images.disk' => 'local', 'import.disk' => 'local', 'invoicing.pdf.disk' => 'local']);

        $results = $this->sectionResults(new ProbeOutcome(null, Exposure::Private));

        $this->assertSame('fail', $results['app-files-disk']->status->value);

        foreach (['catalog images', 'import files', 'invoice PDFs'] as $label) {
            $this->assertStringContainsString($label, $results['app-files-disk']->message);
        }
    }

    public function test_a_failed_probe_fails_the_roundtrip_with_the_reason(): void
    {
        $results = $this->sectionResults(new ProbeOutcome('Aws\S3\Exception\S3Exception (AccessDenied)', Exposure::Private));

        $this->assertSame('fail', $results['app-files-roundtrip']->status->value);
        $this->assertStringContainsString('AccessDenied', $results['app-files-roundtrip']->message);
    }

    public function test_a_bucket_that_answers_anonymous_reads_fails(): void
    {
        $results = $this->sectionResults(new ProbeOutcome(null, Exposure::Public));

        $this->assertSame('fail', $results['app-files-private']->status->value);
    }

    public function test_an_unverifiable_exposure_is_a_warning(): void
    {
        $results = $this->sectionResults(new ProbeOutcome(null, Exposure::Unknown));

        $this->assertSame('warn', $results['app-files-private']->status->value);
    }
}
