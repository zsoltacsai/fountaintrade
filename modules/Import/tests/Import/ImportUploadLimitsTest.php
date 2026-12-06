<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ImportUploadLimitsTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        [$tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
    }

    public function test_an_oversized_file_is_rejected_without_creating_a_run(): void
    {
        config(['import.max_file_bytes' => 64]);

        $this->uploadCsv($this->user, "name;email\n".str_repeat("Anna;anna@example.com\n", 10))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, ImportRun::withoutTenantScope()->count());
    }

    public function test_an_empty_file_is_rejected(): void
    {
        $this->uploadCsv($this->user, '')->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_a_spreadsheet_disguised_as_csv_is_rejected_by_its_content(): void
    {
        $this->uploadCsv($this->user, "PK\x03\x04\x14\x00\x00\x00\x08\x00binary", 'customers.csv')->assertUnprocessable();
        $this->uploadCsv($this->user, "PK\x03\x04\x14\x00\x00\x00\x08\x00binary", 'customers.xlsx')->assertUnprocessable();
        $this->uploadCsv($this->user, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1legacy", 'customers.csv')->assertUnprocessable();
        $this->uploadCsv($this->user, "name\nAnna\n", 'customers.exe')->assertUnprocessable();

        $this->assertSame(0, ImportRun::withoutTenantScope()->count());
    }

    public function test_too_many_columns_are_rejected_on_upload(): void
    {
        config(['import.max_columns' => 3]);

        $this->uploadCsv($this->user, "a;b;c;d;e\n1;2;3;4;5\n")->assertUnprocessable();
    }

    public function test_too_many_rows_fail_the_validation_step(): void
    {
        config(['import.max_rows' => 2]);
        $run = $this->uploadedRun($this->user, "name;email\nA;a@example.com\nB;b@example.com\nC;c@example.com\n");
        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 1])->assertOk();

        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('validation_failed', $run->status->value);
        $this->assertSame('too_many_rows', $run->failure_code);
    }

    public function test_the_mapping_must_name_a_known_field_and_an_existing_column(): void
    {
        $run = $this->uploadedRun($this->user, "name;email\nAnna;anna@example.com\n");

        $this->saveMapping($this->user, $run, ['name' => 0, 'nickname' => 1])->assertUnprocessable();
        $this->saveMapping($this->user, $run, ['name' => 7])->assertUnprocessable();
        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 0])->assertUnprocessable();
        $this->saveMapping($this->user, $run, ['email' => 1])->assertUnprocessable();
    }

    public function test_uploads_are_rate_limited_per_actor(): void
    {
        RateLimiter::clear('import-upload');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->uploadCsv($this->user, "name;email\nAnna;anna@example.com\n")->assertCreated();
        }

        $this->uploadCsv($this->user, "name;email\nAnna;anna@example.com\n")->assertTooManyRequests();
    }
}
