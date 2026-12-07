<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Settings;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PosSettingsTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_manager_reads_and_updates_the_settings_and_the_change_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.sale-sound');

        $this->actingAs($manager)->getJson(route('pos.settings.edit'))
            ->assertOk()
            ->assertJsonPath('sale_sound_available', true)
            ->assertJsonPath('sale_sound_enabled', false)
            ->assertJsonPath('manual_line_requires_approval', false);

        $this->actingAs($manager)
            ->putJson(route('pos.settings.update'), ['sale_sound_enabled' => true, 'manual_line_requires_approval' => true])
            ->assertOk()
            ->assertJsonPath('sale_sound_enabled', true)
            ->assertJsonPath('manual_line_requires_approval', true);

        $this->assertTrue($this->app->make(PosSettings::class)->enabled(PosSettings::SALE_SOUND));
        $this->assertTrue($this->app->make(PosSettings::class)->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_sale_sound_cannot_be_turned_on_while_the_feature_is_off(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->putJson(route('pos.settings.update'), ['sale_sound_enabled' => true])
            ->assertOk()
            ->assertJsonPath('sale_sound_available', false)
            ->assertJsonPath('sale_sound_enabled', false);

        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::SALE_SOUND));
    }

    public function test_a_cashier_cannot_read_or_change_the_settings(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->getJson(route('pos.settings.edit'))->assertForbidden();
        $this->actingAs($cashier)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertForbidden();
    }

    public function test_the_settings_are_isolated_between_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertOk();

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->getJson(route('pos.settings.edit'))
            ->assertOk()
            ->assertJsonPath('manual_line_requires_approval', false);
    }

    public function test_a_manual_line_sale_is_blocked_for_a_cashier_when_approval_is_required(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertOk();

        $this->actingAs($cashier)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null]))
            ->assertForbidden();
        $this->assertSame(0, Sale::withoutTenantScope()->count());

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null]))
            ->assertCreated();
        $this->assertSame(1, Sale::withoutTenantScope()->count());
    }

    public function test_a_catalogue_line_does_not_need_the_manual_line_approval(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'CAT-1']);
        $this->setStock($tenantId, $locationId, $productId, '5');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertOk();

        $this->actingAs($cashier)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [['product_sku' => 'CAT-1', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'standard']],
            ]))
            ->assertCreated();
    }

    public function test_a_gross_priced_manual_line_is_split_into_net_and_vat_and_summed_in_the_closing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Gross priced',
                    'quantity' => '1',
                    'unit_price' => '1270',
                    'price_basis' => 'gross',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 1270)
            ->assertJsonPath('sale.net_total', 1000)
            ->assertJsonPath('sale.vat_total', 270);

        $line = DB::table('pos_sale_lines')->first();
        $this->assertNotNull($line);
        $this->assertSame(1, (int) $line->is_manual);

        $preview = $this->actingAs($manager)->getJson(route('pos.closings.index'));
        $preview->assertOk()
            ->assertJsonPath('preview.manual_lines.sales_line_count', 1)
            ->assertJsonPath('preview.manual_lines.returns_line_count', 0);
    }

    public function test_an_unchanged_value_is_neither_written_nor_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => false])->assertOk();
        $this->assertSame(0, DB::table('pos_settings')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->count());

        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertOk();
        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['manual_line_requires_approval' => true])->assertOk();

        $this->assertSame(1, DB::table('pos_settings')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->count());
    }

    public function test_a_concurrent_first_write_of_the_same_key_falls_back_to_an_update(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $lookups = 0;
        DB::listen(static function (QueryExecuted $query) use (&$lookups, $tenantId): void {
            if ($lookups >= 2 || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, 'pos_settings')) {
                return;
            }

            $lookups++;

            if ($lookups === 2) {
                DB::table('pos_settings')->insert([
                    'tenant_id' => $tenantId,
                    'key' => PosSettings::MANUAL_LINE_REQUIRES_APPROVAL,
                    'value' => '0',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $changed = $this->app->make(PosSettings::class)->set(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL, true);

        $this->assertTrue($changed);
        $this->assertTrue($this->app->make(PosSettings::class)->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL));
        $this->assertSame(1, DB::table('pos_settings')->count());
    }

    public function test_the_manual_line_permissions_follow_the_role_matrix(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Owner);
        $this->actAsTenant($tenantId);

        $expected = [
            [SystemRole::Owner, true, true],
            [SystemRole::Manager, true, true],
            [SystemRole::Cashier, true, false],
            [SystemRole::Accountant, false, false],
        ];

        foreach ($expected as [$role, $manualLine, $approve]) {
            $user = $this->addTenantMember($tenantId, $role);

            $this->assertSame($manualLine, $user->can('pos.sales.manual-line'), "{$role->value} manual-line");
            $this->assertSame($approve, $user->can('pos.sales.approve-manual-line'), "{$role->value} approve-manual-line");
        }
    }
}
