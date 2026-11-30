<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Authorization;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        yield 'catalog.products.view owner' => ['catalog.products.view', SystemRole::Owner, true];
        yield 'catalog.products.view manager' => ['catalog.products.view', SystemRole::Manager, true];
        yield 'catalog.products.view cashier' => ['catalog.products.view', SystemRole::Cashier, false];
        yield 'catalog.products.view accountant' => ['catalog.products.view', SystemRole::Accountant, false];
        yield 'catalog.products.manage owner' => ['catalog.products.manage', SystemRole::Owner, true];
        yield 'catalog.products.manage manager' => ['catalog.products.manage', SystemRole::Manager, true];
        yield 'catalog.products.manage cashier' => ['catalog.products.manage', SystemRole::Cashier, false];
        yield 'catalog.products.manage accountant' => ['catalog.products.manage', SystemRole::Accountant, false];
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $permission === 'catalog.products.view'
            ? $this->actingAs($user)->getJson(route('catalog.products.index'))
            : $this->actingAs($user)->postJson(route('catalog.products.store'), [
                'sku' => 'MATRIX-'.bin2hex(random_bytes(4)),
                'name' => 'Matrix product',
                'type' => ProductType::FinishedGood->value,
                'active' => true,
            ]);

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }
}
