<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        /** @var list<array{string, list<array{SystemRole, bool}>}> $matrix */
        $matrix = [
            ['inventory.locations.view', [[SystemRole::Owner, true], [SystemRole::Manager, true], [SystemRole::Cashier, false], [SystemRole::Accountant, false]]],
            ['inventory.locations.manage', [[SystemRole::Owner, true], [SystemRole::Manager, true], [SystemRole::Cashier, false], [SystemRole::Accountant, false]]],
            ['inventory.stock.view', [[SystemRole::Owner, true], [SystemRole::Manager, true], [SystemRole::Cashier, false], [SystemRole::Accountant, false]]],
            ['inventory.stock.manage', [[SystemRole::Owner, true], [SystemRole::Manager, true], [SystemRole::Cashier, false], [SystemRole::Accountant, false]]],
        ];

        foreach ($matrix as [$permission, $roles]) {
            foreach ($roles as [$role, $allowed]) {
                yield "{$permission} {$role->value}" => [$permission, $role, $allowed];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'MATRIX-1');
        $this->actAsTenant($tenantId);

        $response = $this->probe($permission, $user, $location->id);

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}], got {$response->getStatusCode()}.");
        } else {
            $response->assertForbidden();
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function probe(string $permission, User $user, int $locationId): TestResponse
    {
        return match ($permission) {
            'inventory.locations.view' => $this->actingAs($user)->getJson(route('inventory.locations.index')),
            'inventory.locations.manage' => $this->actingAs($user)->postJson(route('inventory.locations.store'), [
                'code' => 'MATRIX-'.bin2hex(random_bytes(3)),
                'name' => 'Matrix shop',
            ]),
            'inventory.stock.view' => $this->actingAs($user)->getJson(route('inventory.stock.index')),
            'inventory.stock.manage' => $this->actingAs($user)->postJson(route('inventory.stock.movements.store', ['location' => $locationId]), [
                'product_sku' => 'MATRIX-1',
                'reason' => 'receipt',
                'quantity' => '1',
            ]),
            default => $this->fail("No HTTP probe for [{$permission}]."),
        };
    }
}
