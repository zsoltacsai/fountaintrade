<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantUser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class TenantUserRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_tenant_user_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('core_tenant_user'));
        $this->assertTrue(Schema::hasColumns('core_tenant_user', [
            'id',
            'tenant_id',
            'user_id',
            'status',
            'joined_at',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_a_user_can_belong_to_multiple_tenants_with_typed_pivot(): void
    {
        $tenantA = Tenant::create(['name' => 'Alpha Shop']);
        $tenantB = Tenant::create(['name' => 'Beta Shop']);
        $accountant = User::factory()->create(['name' => 'Accountant']);
        $joinedAt = now()->startOfSecond();

        $tenantA->users()->attach($accountant->id, [
            'status' => TenantMembershipStatus::Active->value,
            'joined_at' => $joinedAt,
        ]);

        $tenantB->users()->attach($accountant->id, [
            'status' => TenantMembershipStatus::Suspended->value,
            'joined_at' => $joinedAt->subDay(),
        ]);

        $loadedUser = User::query()->with('tenants')->findOrFail($accountant->id);

        $this->assertCount(2, $loadedUser->tenants);
        $this->assertSame(['Alpha Shop', 'Beta Shop'], $loadedUser->tenants->pluck('name')->sort()->values()->all());

        /** @var Tenant $firstMembership */
        $firstMembership = $loadedUser->tenants->firstWhere('id', $tenantA->id);
        /** @var TenantUser $pivotA */
        $pivotA = $firstMembership->getRelation('pivot');
        $this->assertInstanceOf(TenantUser::class, $pivotA);
        $this->assertSame(TenantMembershipStatus::Active, $pivotA->status);
        $this->assertNotNull($pivotA->joined_at);

        /** @var Tenant $secondMembership */
        $secondMembership = $loadedUser->tenants->firstWhere('id', $tenantB->id);
        /** @var TenantUser $pivotB */
        $pivotB = $secondMembership->getRelation('pivot');
        $this->assertSame(TenantMembershipStatus::Suspended, $pivotB->status);

        $this->assertSame([$accountant->id], $tenantA->users()->pluck('users.id')->all());
    }

    public function test_duplicate_tenant_user_pair_is_rejected_by_unique_constraint(): void
    {
        $tenant = Tenant::create(['name' => 'Unique Shop']);
        $user = User::factory()->create();

        $tenant->users()->attach($user->id, [
            'status' => TenantMembershipStatus::Active->value,
            'joined_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        $tenant->users()->attach($user->id, [
            'status' => TenantMembershipStatus::Active->value,
            'joined_at' => now(),
        ]);
    }
}
