<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithReportTenants;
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
            [SystemRole::Accountant, true],
        ] as [$role, $allowed]) {
            yield "reports.view {$role->value}" => ['reports.view', $role, $allowed];
            yield "reports.export {$role->value}" => ['reports.export', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $permission === 'reports.view'
            ? $this->actingAs($user)->get(route('reports.index'))
            : $this->actingAs($user)->get(route('reports.export', ['report' => 'sales']));

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }
}
