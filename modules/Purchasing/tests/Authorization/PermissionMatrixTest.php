<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithPurchasingTenants;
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
            yield "purchasing.view {$role->value}" => ['purchasing.view', $role, $allowed];
            yield "purchasing.manage {$role->value}" => ['purchasing.manage', $role, $allowed];
            yield "purchasing.receipts.reverse {$role->value}" => ['purchasing.receipts.reverse', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);
        $receiptId = $permission === 'purchasing.receipts.reverse' ? $this->recordedReceipt($tenantId) : 0;

        $response = match ($permission) {
            'purchasing.view' => $this->actingAs($user)->getJson(route('purchasing.index')),
            'purchasing.receipts.reverse' => $this->actingAs($user)->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'matrix check']),
            default => $this->actingAs($user)->postJson(route('purchasing.suppliers.store'), $this->supplierPayload()),
        };

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }

    private function recordedReceipt(int $tenantId): int
    {
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);

        return (int) $this->actingAs($this->addMember($tenantId, SystemRole::Manager))
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))
            ->json('receipt.id');
    }
}
