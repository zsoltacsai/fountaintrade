<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('large-run')]
final class ImportLargeRunTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const int ROWS = 10500;

    private const int PHASE_SECONDS = 900;

    private const int MEMORY_GROWTH_BYTES = 256 * 1024 * 1024;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.undo');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    private function report(string $phase, float $seconds, int $memoryBefore): void
    {
        gc_collect_cycles();

        fwrite(STDERR, sprintf("\n[large-run] %s: %.1fs, memory growth %.1f MB, peak %.0f MB\n", $phase, $seconds, (memory_get_usage(true) - $memoryBefore) / 1048576, memory_get_peak_usage(true) / 1048576));

        $this->assertLessThan(self::PHASE_SECONDS, $seconds, $phase.' took too long');
        $this->assertLessThan(self::MEMORY_GROWTH_BYTES, memory_get_usage(true) - $memoryBefore, $phase.' grew the memory too much');
    }

    public function test_a_ten_thousand_row_run_is_imported_and_then_reverted_in_bounded_time_and_memory(): void
    {
        $lines = ['name;email'];

        for ($index = 1; $index <= self::ROWS; $index++) {
            $lines[] = 'Customer '.$index.';customer'.$index.'@example.test';
        }

        $run = $this->uploadedRun($this->user, implode("\n", $lines)."\n");
        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 1])->assertOk();

        $memory = memory_get_usage(true);
        $started = microtime(true);
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->report('validate', microtime(true) - $started, $memory);
        $this->assertSame(self::ROWS, $run->refresh()->rows_created);

        $memory = memory_get_usage(true);
        $started = microtime(true);
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
        $this->report('apply', microtime(true) - $started, $memory);

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(self::ROWS, $run->rows_created);
        $this->assertSame(0, $run->rows_failed);
        $this->assertSame(self::ROWS, DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(self::ROWS, DB::table('import_run_changes')->where('run_id', $run->id)->count());

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame(self::ROWS, $show->json('revert.pending'));
        $this->assertTrue($show->json('revert.available'));

        $memory = memory_get_usage(true);
        $started = microtime(true);
        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertOk();
        $this->report('revert', microtime(true) - $started, $memory);

        $run = ImportRun::query()->withoutGlobalScopes()->findOrFail($run->id);
        $this->assertSame('reverted', $run->status->value);
        $this->assertSame(self::ROWS, $run->rows_reverted);
        $this->assertSame(0, $run->rows_revert_skipped);
        $this->assertSame(0, DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('import_run_changes')->where('run_id', $run->id)->whereNull('revert_outcome')->count());
    }
}
