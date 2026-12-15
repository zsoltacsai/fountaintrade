<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Authorization;

use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        foreach ([
            [SystemRole::Owner, true],
            [SystemRole::Manager, true],
            [SystemRole::Cashier, true],
            [SystemRole::Accountant, false],
        ] as [$role, $allowed]) {
            yield "cash-management.view {$role->value}" => ['cash-management.view', $role, $allowed];
            yield "cash-management.manage {$role->value}" => ['cash-management.manage', $role, $allowed];
        }

        foreach ([
            [SystemRole::Owner, true],
            [SystemRole::Manager, true],
            [SystemRole::Cashier, false],
            [SystemRole::Accountant, false],
        ] as [$role, $allowed]) {
            yield "cash-management.registers.manage {$role->value}" => ['cash-management.registers.manage', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $response = match ($permission) {
            'cash-management.view' => $this->actingAs($user)->getJson(route('cash.index')),
            'cash-management.manage' => $this->actingAs($user)->postJson(route('cash.open'), [
                'register_id' => 999999,
                'opening_float' => '0',
            ]),
            default => $this->actingAs($user)->postJson(route('cash.registers.store'), [
                'location_id' => $locationId,
                'name' => 'Front desk',
            ]),
        };

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201, 422], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }
}
