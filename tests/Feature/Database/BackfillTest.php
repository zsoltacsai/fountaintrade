<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Database\Fixtures\CopyTitleToName;
use Tests\TestCase;

final class BackfillTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
        CopyTitleToName::reset();

        Schema::dropIfExists(CopyTitleToName::TABLE);
        Schema::create(CopyTitleToName::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->string('name')->nullable();
            $table->index(['tenant_id', 'id']);
        });

        foreach ([1 => 5, 2 => 3] as $tenant => $rows) {
            foreach (range(1, $rows) as $row) {
                DB::table(CopyTitleToName::TABLE)->insert(['tenant_id' => $tenant, 'title' => "t{$tenant}-{$row}"]);
            }
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(CopyTitleToName::TABLE);

        parent::tearDown();
    }

    public function test_every_tenant_is_copied_in_batches(): void
    {
        $this->assertSame(2, CopyTitleToName::dispatchForTenants());

        $this->assertSame(0, DB::table(CopyTitleToName::TABLE)->whereNull('name')->count());
        $this->assertSame(0, DB::table(CopyTitleToName::TABLE)->whereColumn('name', '!=', 'title')->count());
        $this->assertSame(5, CopyTitleToName::$batches);
        $this->assertSame([1, 2], CopyTitleToName::$completed);
    }

    public function test_a_tenant_backfill_leaves_other_tenants_untouched(): void
    {
        CopyTitleToName::dispatchForTenants([2]);

        $this->assertSame(0, DB::table(CopyTitleToName::TABLE)->where('tenant_id', 2)->whereNull('name')->count());
        $this->assertSame(5, DB::table(CopyTitleToName::TABLE)->where('tenant_id', 1)->whereNull('name')->count());
    }

    public function test_a_failed_batch_keeps_the_finished_batches_and_a_rerun_resumes(): void
    {
        CopyTitleToName::$failOnBatch = 2;

        try {
            CopyTitleToName::dispatch(1);
            $this->fail('The second batch should fail.');
        } catch (RuntimeException) {
        }

        $this->assertSame(2, DB::table(CopyTitleToName::TABLE)->where('tenant_id', 1)->whereNotNull('name')->count());

        CopyTitleToName::reset();
        CopyTitleToName::dispatch(1);

        $this->assertSame(0, DB::table(CopyTitleToName::TABLE)->where('tenant_id', 1)->whereNull('name')->count());
        $this->assertSame(2, CopyTitleToName::$batches);
    }

    public function test_the_next_batch_is_queued_with_the_cursor(): void
    {
        Queue::fake();
        $firstKeys = DB::table(CopyTitleToName::TABLE)->where('tenant_id', 1)->orderBy('id')->limit(2)->pluck('id')->all();

        (new CopyTitleToName(1))->handle(app('db'));

        Queue::assertPushed(CopyTitleToName::class, fn (CopyTitleToName $job): bool => $job->tenant === 1 && $job->after === $firstKeys[1]);
        $this->assertSame(2, DB::table(CopyTitleToName::TABLE)->whereNotNull('name')->count());
    }
}
