<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithPosTenants;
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
            yield "pos.sales.view {$role->value}" => ['pos.sales.view', $role, $allowed];
            yield "pos.sales.sell {$role->value}" => ['pos.sales.sell', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $response = $permission === 'pos.sales.view'
            ? $this->actingAs($user)->getJson(route('pos.index'))
            : $this->actingAs($user)->postJson(route('pos.store'), $this->salePayload($locationId));

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }
}
