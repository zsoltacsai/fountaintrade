<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ImportTenantIsolationTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    public function test_another_tenants_run_is_not_found_on_every_endpoint(): void
    {
        $this->prepareImports();
        [$tenantA, $userA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $userB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $run = $this->uploadedRun($userA, "name;email\nAnna;anna@example.com\n");
        $this->saveMapping($userA, $run, ['name' => 0, 'email' => 1])->assertOk();

        $this->actAsTenant($tenantB);

        $this->actingAs($userB)->getJson(route('import.runs.show', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), ['mapping' => ['name' => 0]])->assertNotFound();
        $this->actingAs($userB)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->postJson(route('import.runs.start', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->postJson(route('import.runs.cancel', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->postJson(route('import.runs.resume', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->get(route('import.runs.errors', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($userB)->deleteJson(route('import.runs.file.destroy', ['run' => $run->id]))->assertNotFound();

        $this->actingAs($userB)->getJson(route('import.index'))->assertOk()->assertJsonCount(0, 'runs');
        $this->assertSame('mapped', $this->runStatus($run));
    }

    public function test_the_import_writes_only_into_the_runs_own_tenant(): void
    {
        $this->prepareImports();
        [$tenantA, $userA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $run = $this->uploadedRun($userA, "name;email\nAnna;anna@example.com\n");
        $this->saveMapping($userA, $run, ['name' => 0, 'email' => 1])->assertOk();
        $this->actingAs($userA)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($userA)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $this->assertSame($tenantA, ImportRun::withoutTenantScope()->findOrFail($run->id)->tenant_id);
        $this->assertSame(1, DB::table('customers_customers')->where('tenant_id', $tenantA)->count());
        $this->assertSame(0, DB::table('customers_customers')->where('tenant_id', $tenantB)->count());
    }

    public function test_a_tenant_matches_only_its_own_customers_by_key(): void
    {
        $this->prepareImports();
        [$tenantA, $userA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $userB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $run = $this->uploadedRun($userA, "name;email\nAnna;same@example.com\n");
        $this->saveMapping($userA, $run, ['name' => 0, 'email' => 1])->assertOk();
        $this->actingAs($userA)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($userA)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $this->actAsTenant($tenantB);
        $second = $this->uploadedRun($userB, "name;email\nBéla;same@example.com\n");
        $this->saveMapping($userB, $second, ['name' => 0, 'email' => 1])->assertOk();
        $this->actingAs($userB)->postJson(route('import.runs.validate', ['run' => $second->id]))->assertOk();

        $this->assertSame(1, $second->refresh()->rows_created);
        $this->assertSame(0, $second->rows_updated);
    }
}
