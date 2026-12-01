<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        foreach ([
            [SystemRole::Owner, true, true],
            [SystemRole::Manager, true, true],
            [SystemRole::Cashier, false, false],
            [SystemRole::Accountant, true, false],
        ] as [$role, $canView, $canManage]) {
            yield "invoicing.invoices.view {$role->value}" => ['invoicing.invoices.view', $role, $canView];
            yield "invoicing.invoices.manage {$role->value}" => ['invoicing.invoices.manage', $role, $canManage];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $permission === 'invoicing.invoices.view'
            ? $this->actingAs($user)->getJson(route('invoicing.index'))
            : $this->actingAs($user)->postJson(route('invoicing.store'), $this->invoicePayload());

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }
}
