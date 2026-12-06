<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Authorization;

use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        foreach ([
            [SystemRole::Owner, true],
            [SystemRole::Manager, true],
            [SystemRole::Cashier, false],
            [SystemRole::Accountant, false],
        ] as [$role, $allowed]) {
            yield "billing.subscription.view {$role->value}" => ['billing.subscription.view', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        $this->enableBilling();
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->getJson('/app/billing');

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }
}
