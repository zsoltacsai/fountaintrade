<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        $matrix = [
            'manufacturing.orders.view' => [SystemRole::Owner, SystemRole::Manager, SystemRole::Accountant],
            'manufacturing.settings.manage' => [SystemRole::Owner],
        ];

        foreach ($matrix as $permission => $allowedRoles) {
            foreach (SystemRole::cases() as $role) {
                yield "{$permission} {$role->value}" => [$permission, $role, in_array($role, $allowedRoles, true)];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $permission === 'manufacturing.orders.view'
            ? $this->actingAs($user)->getJson(route('manufacturing.index'))
            : $this->actingAs($user)->getJson(route('manufacturing.settings.edit'));

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }
}
