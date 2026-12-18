<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditFilter;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditLogReader;
use FountainTrade\Core\Contracts\Audit\AuditOrigin;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditOriginTest extends TestCase
{
    use InteractsWithAuditLog;
    use RefreshDatabase;

    public function test_an_entry_without_an_origin_is_stored_as_ui(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $this->app->make(AuditLog::class)->record(new AuditEntry('tenant.settings.updated', tenantId: $tenant->id));

        $this->assertSame('ui', $this->auditRow('tenant.settings.updated')['origin']);
    }

    public function test_every_origin_is_stored_and_read_back(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $audit = $this->app->make(AuditLog::class);

        foreach (AuditOrigin::cases() as $origin) {
            $audit->record(new AuditEntry('test.'.$origin->value, tenantId: $tenant->id, origin: $origin));
        }

        $read = $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, fn (): array => $audit->recent());
        $byAction = [];

        foreach ($read as $record) {
            $byAction[$record->action] = $record->origin;
        }

        $this->assertCount(count(AuditOrigin::cases()), $byAction);

        foreach (AuditOrigin::cases() as $origin) {
            $this->assertSame($origin, $byAction['test.'.$origin->value]);
        }
    }

    public function test_the_origin_filter_returns_only_that_origin_of_the_tenant(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $other = Tenant::create(['name' => 'Beta Store']);
        $audit = $this->app->make(AuditLog::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $audit->record(new AuditEntry('stock.adjusted', tenantId: $tenant->id, origin: AuditOrigin::Ai));
        $audit->record(new AuditEntry('stock.adjusted', tenantId: $tenant->id));
        $audit->record(new AuditEntry('stock.adjusted', tenantId: $other->id, origin: AuditOrigin::Ai));

        $page = $context->runAs($tenant->id, fn () => $this->app->make(AuditLogReader::class)->search(new AuditFilter(origin: AuditOrigin::Ai)));

        $this->assertCount(1, $page->records);
        $this->assertSame($tenant->id, $page->records[0]->tenantId);
        $this->assertSame(AuditOrigin::Ai, $page->records[0]->origin);
    }

    public function test_an_unknown_stored_origin_reads_as_ui(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $this->app->make(AuditLog::class)->record(new AuditEntry('tenant.settings.updated', tenantId: $tenant->id));
        DB::table('core_audit_logs')->update(['origin' => 'future']);

        $read = $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, fn (): array => $this->app->make(AuditLog::class)->recent());

        $this->assertSame(AuditOrigin::Ui, $read[0]->origin);
    }

    public function test_a_row_written_without_the_column_gets_the_default(): void
    {
        DB::table('core_audit_logs')->insert(['action' => 'legacy.write', 'occurred_at' => now()->format('Y-m-d H:i:s')]);

        $this->assertSame('ui', $this->auditRow('legacy.write')['origin']);
    }
}
