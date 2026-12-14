<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Lifecycle\OwnInvoicingDataPurger;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnInvoicingDataPurgerTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_purger_is_tagged_and_removes_only_the_given_tenants_settings(): void
    {
        $this->useProfiles();
        [$tenantA, $ownerA] = $this->tenantWithMember();
        [$tenantB, $ownerB] = $this->tenantWithMember();

        foreach ([[$tenantA, $ownerA], [$tenantB, $ownerB]] as [$tenant, $owner]) {
            $this->actAsTenant($tenant);
            $this->app->forgetInstance(OwnInvoicerActivation::class);
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        }

        $tagged = collect($this->app->tagged(TenantDataPurger::TAG))->filter(static fn (TenantDataPurger $purger): bool => $purger instanceof OwnInvoicingDataPurger);
        $this->assertCount(1, $tagged);
        $this->assertSame('invoicing-own', $tagged->first()->module());

        $this->assertSame(1, $this->app->make(OwnInvoicingDataPurger::class)->purge($tenantA));

        $this->assertSame(0, DB::table('invoicing_own_settings')->where('tenant_id', $tenantA)->count());
        $this->assertSame(1, DB::table('invoicing_own_settings')->where('tenant_id', $tenantB)->count());
    }

    public function test_the_activation_evidence_survives_the_purge_and_the_deletion_of_the_tenant_row(): void
    {
        $this->useProfiles();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $this->app->make(OwnInvoicingDataPurger::class)->purge($tenantId);
        $this->assertSame(1, DB::table('invoicing_own_activation_evidence')->where('tenant_id', $tenantId)->count());

        DB::table('tenants')->where('id', $tenantId)->delete();

        $this->assertSame(0, DB::table('invoicing_own_settings')->where('tenant_id', $tenantId)->count());
        $evidence = DB::table('invoicing_own_activation_evidence')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($evidence);
        $this->assertSame('activated', $evidence->event);
        $this->assertSame($owner->id, (int) $evidence->actor_user_id);
    }
}
