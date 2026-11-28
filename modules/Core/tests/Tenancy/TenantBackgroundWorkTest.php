<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Providers\CoreServiceProvider;
use FountainTrade\Core\Tests\Tenancy\Fixtures\ExplicitTenantJob;
use FountainTrade\Core\Tests\Tenancy\Fixtures\TenantRecordingJob;
use FountainTrade\Core\Tests\Tenancy\Fixtures\TenantScopedNote;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;
use Tests\TestCase;

final class TenantBackgroundWorkTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();

        TenantRecordingJob::reset();
        ExplicitTenantJob::reset();

        Schema::dropIfExists('core_test_tenant_notes');
        Schema::create('core_test_tenant_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('title');
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });
    }

    protected function tearDown(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        Schema::dropIfExists('core_test_tenant_notes');
        DB::table('jobs')->delete();
        Tenant::withTrashed()->forceDelete();

        parent::tearDown();
    }

    public function test_a_sync_queued_job_runs_in_the_dispatched_tenants_context_and_restores_previous_context(): void
    {
        config(['queue.default' => 'sync']);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Alpha-1']));
        TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Beta-1']));

        $manager->set($tenantA->id);
        TenantRecordingJob::dispatch(createTitle: 'Alpha-2');

        $this->assertSame((string) $tenantA->id, $context->currentTenantId());
        $this->assertSame([
            ['tenant_id' => (string) $tenantA->id, 'notes' => ['Alpha-1']],
        ], TenantRecordingJob::$observations);

        $this->assertSame(['Alpha-1', 'Alpha-2'], TenantScopedNote::forTenant($tenantA, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));
        $this->assertSame(['Beta-1'], TenantScopedNote::forTenant($tenantB, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));
    }

    public function test_a_failed_queued_job_still_restores_the_previous_tenant_context(): void
    {
        config(['queue.default' => 'sync']);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        $manager->set($tenantB->id);

        try {
            $manager->runAs($tenantA->id, static function (): void {
                TenantRecordingJob::dispatch(shouldFail: true);
            });
            $this->fail('The job exception should bubble up on sync queue.');
        } catch (RuntimeException) {
        }

        $this->assertSame((string) $tenantB->id, $context->currentTenantId());
    }

    public function test_nested_jobs_isolate_each_other_and_restore_contexts_in_lifo_order(): void
    {
        config(['queue.default' => 'sync']);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'A-initial']));
        TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'B-initial']));

        $manager->runAs($tenantA->id, static function () use ($tenantB): void {
            TenantRecordingJob::dispatch(nestedTenantId: $tenantB->id);
        });

        $this->assertNull($context->currentTenantId());
        $this->assertSame([
            ['tenant_id' => (string) $tenantA->id, 'notes' => ['A-initial']],
            ['tenant_id' => (string) $tenantA->id, 'notes' => ['A-initial']],
        ], TenantRecordingJob::$observations);
        $this->assertSame([
            ['tenant_id' => (string) $tenantB->id, 'notes' => ['B-initial']],
        ], ExplicitTenantJob::$observations);
        $this->assertSame(['B-initial', 'nested-child'], TenantScopedNote::forTenant($tenantB, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));
    }

    public function test_a_job_dispatched_without_tenant_context_cannot_access_tenant_data(): void
    {
        config(['queue.default' => 'sync']);

        $tenant = Tenant::create(['name' => 'Tenant A']);
        TenantScopedNote::forTenant($tenant, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Private']));

        $this->expectException(MissingTenantContext::class);
        TenantRecordingJob::dispatch();
    }

    public function test_a_database_queued_job_carries_tenant_id_through_worker_execution_and_restores_context(): void
    {
        config(['queue.default' => 'database']);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Alpha-queued']));
        TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Beta-queued']));

        $manager->runAs($tenantA->id, static function (): void {
            TenantRecordingJob::dispatch(createTitle: 'Created-in-worker');
        });

        $this->assertNull($context->currentTenantId());
        $this->assertSame(1, DB::table('jobs')->count());

        $payload = json_decode((string) DB::table('jobs')->value('payload'), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($payload);
        $this->assertSame((string) $tenantA->id, $payload['tenant_id'] ?? null);

        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $this->assertNull($context->currentTenantId());
        $this->assertSame([
            ['tenant_id' => (string) $tenantA->id, 'notes' => ['Alpha-queued']],
        ], TenantRecordingJob::$observations);
        $this->assertSame(['Alpha-queued', 'Created-in-worker'], TenantScopedNote::forTenant($tenantA, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));
        $this->assertSame(['Beta-queued'], TenantScopedNote::forTenant($tenantB, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));

        ExplicitTenantJob::dispatch($tenantB->id, 'Explicit-worker');
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $this->assertNull($context->currentTenantId());
        $this->assertSame(['Beta-queued', 'Explicit-worker'], TenantScopedNote::forTenant($tenantB, fn (): array => TenantScopedNote::query()->orderBy('id')->pluck('title')->all()));
    }

    public function test_scheduler_helpers_run_isolated_per_tenant_and_restore_context(): void
    {
        $active = Tenant::create(['name' => 'Active Shop', 'status' => TenantStatus::Active]);
        $trial = Tenant::create(['name' => 'Trial Shop', 'status' => TenantStatus::Trial]);
        $suspended = Tenant::create(['name' => 'Suspended Shop', 'status' => TenantStatus::Suspended]);
        $deleted = Tenant::create(['name' => 'Deleted Shop']);
        $deleted->delete();

        TenantScopedNote::forTenant($active, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Active Note']));
        TenantScopedNote::forTenant($trial, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Trial Note']));
        TenantScopedNote::forTenant($suspended, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Suspended Note']));

        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);
        $seen = [];

        $manager->forEachTenant(function (string $tenantId) use (&$seen, $context): void {
            $seen[$tenantId] = TenantScopedNote::query()->pluck('title')->all();
            $this->assertSame($tenantId, $context->currentTenantId());
        });

        $this->assertNull($context->currentTenantId());
        $this->assertSame([
            (string) $active->id => ['Active Note'],
            (string) $trial->id => ['Trial Note'],
        ], $seen);

        $scheduledNotes = [];
        $event = $this->app->make(Schedule::class)
            ->call(function () use (&$scheduledNotes, $context): void {
                $scheduledNotes = [
                    'tenant' => $context->currentTenantId(),
                    'notes' => TenantScopedNote::query()->pluck('title')->all(),
                ];
            })
            ->forTenant($trial->id);

        $event->run($this->app);

        $this->assertNull($context->currentTenantId());
        $this->assertSame([
            'tenant' => (string) $trial->id,
            'notes' => ['Trial Note'],
        ], $scheduledNotes);
    }

    public function test_scheduler_for_tenant_rejects_subprocess_command_events(): void
    {
        $this->expectException(LogicException::class);

        $this->app->make(Schedule::class)->command('about')->forTenant(1);
    }

    public function test_repeated_boot_does_not_duplicate_hooks_or_leak_prior_tenant_into_contextless_jobs(): void
    {
        $provider = $this->app->getProvider(CoreServiceProvider::class);
        $this->assertInstanceOf(CoreServiceProvider::class, $provider);

        $provider->boot();
        $provider->boot();

        $tenant = Tenant::create(['name' => 'Tenant A']);
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        config(['queue.default' => 'database']);

        $manager->runAs($tenant->id, static function (): void {
            TenantRecordingJob::dispatch(createTitle: 'Scoped');
        });

        $this->assertNull($context->currentTenantId());

        TenantRecordingJob::dispatch();

        /** @var list<string> $rawPayloads */
        $rawPayloads = DB::table('jobs')->orderBy('id')->pluck('payload')->all();
        $this->assertCount(2, $rawPayloads);

        $firstPayload = json_decode($rawPayloads[0], true, 16, JSON_THROW_ON_ERROR);
        $secondPayload = json_decode($rawPayloads[1], true, 16, JSON_THROW_ON_ERROR);

        $this->assertIsArray($firstPayload);
        $this->assertIsArray($secondPayload);
        $this->assertSame((string) $tenant->id, $firstPayload['tenant_id'] ?? null);
        $this->assertArrayHasKey('tenant_id', $secondPayload);
        $this->assertNull($secondPayload['tenant_id']);

        config(['queue.default' => 'sync']);
        TenantScopedNote::forTenant($tenant, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Alpha']));

        $manager->runAs($tenant->id, static function (): void {
            TenantRecordingJob::dispatch();
        });

        $this->assertNull($context->currentTenantId());
        $this->expectException(MissingTenantContext::class);
        TenantRecordingJob::dispatch();
    }
}
