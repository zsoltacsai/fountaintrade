<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Settings\PosSettings;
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
        $matrix = [
            'pos.sales.view' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, false],
            ],
            'pos.sales.sell' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, false],
            ],
            'pos.returns.manage' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, false],
            ],
            'pos.closings.view' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, true],
            ],
            'pos.closings.manage' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, false],
            ],
            'pos.sales.manual-line' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, true],
                [SystemRole::Accountant, false],
            ],
            'pos.sales.approve-manual-line' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, false],
                [SystemRole::Accountant, false],
            ],
            'pos.settings.manage' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, false],
                [SystemRole::Accountant, false],
            ],
            'pos.devices.manage' => [
                [SystemRole::Owner, true],
                [SystemRole::Manager, true],
                [SystemRole::Cashier, false],
                [SystemRole::Accountant, false],
            ],
        ];

        foreach ($matrix as $permission => $roles) {
            foreach ($roles as [$role, $allowed]) {
                yield "{$permission} {$role->value}" => [$permission, $role, $allowed];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        if ($permission === 'pos.sales.approve-manual-line') {
            $this->app->make(PosSettings::class)->set(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL, true);
        }

        if ($permission === 'pos.devices.manage') {
            $this->enableFeature('pos.offline');
        }

        if ($permission === 'pos.returns.manage') {
            [$_other, $manager] = $this->tenantWithMember(SystemRole::Manager);
            $saleId = $this->createSaleFor($tenantId, $locationId, $manager->id);
            $this->actAsTenant($tenantId);

            $response = $this->actingAs($user)->postJson(route('pos.returns.storno', ['sale' => $saleId]), []);
        } else {
            $response = match ($permission) {
                'pos.sales.view' => $this->actingAs($user)->getJson(route('pos.index')),
                'pos.sales.sell' => $this->actingAs($user)->postJson(route('pos.store'), $this->salePayload($locationId)),
                'pos.closings.view' => $this->actingAs($user)->getJson(route('pos.closings.index')),
                'pos.closings.manage' => $this->actingAs($user)->postJson(route('pos.closings.store'), ['date' => now()->subDays(2)->toDateString()]),
                'pos.sales.manual-line' => $this->actingAs($user)->postJson(route('pos.store'), $this->salePayload($locationId)),
                'pos.sales.approve-manual-line' => $this->actingAs($user)->postJson(route('pos.store'), $this->salePayload($locationId)),
                'pos.settings.manage' => $this->actingAs($user)->getJson(route('pos.settings.edit')),
                'pos.devices.manage' => $this->actingAs($user)->getJson(route('pos.devices.index')),
                default => $this->fail("Unhandled permission [{$permission}]."),
            };
        }

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }

    private function createSaleFor(int $tenantId, int $locationId, int $actorId): int
    {
        $sale = Sale::forTenant((string) $tenantId, function () use ($locationId, $actorId): Sale {
            $sale = Sale::query()->create([
                'location_id' => $locationId,
                'customer_id' => null,
                'currency_code' => 'HUF',
                'payment_method' => 'card',
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
                'paid_total' => 1270,
                'change_total' => 0,
                'note' => null,
                'receipt_token' => bin2hex(random_bytes(32)),
                'actor_id' => $actorId,
                'completed_at' => now(),
            ]);

            $sale->lines()->create([
                'product_id' => null,
                'description' => 'Probe item',
                'quantity' => '1.000',
                'unit_price_net' => 1000,
                'vat_rate_basis_points' => 2700,
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
            ]);

            return $sale;
        });

        return $sale->id;
    }
}
