<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests;

use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tools\BuiltInTools;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolOutcome;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolResult;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RegisteredToolsTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tools(): iterable
    {
        foreach (BuiltInTools::all() as $tool) {
            yield $tool::definition()->name => [$tool::definition()->name];
        }
    }

    /**
     * @return array{input: array<string, mixed>, marker: string}
     */
    private function scenario(string $tool, int $tenantId, int $variant): array
    {
        $sku = 'MARK-'.$variant.'-'.$tenantId.'-'.$tool;

        switch ($tool) {
            case 'search_products':
                $this->product($tenantId, $sku);

                return ['input' => ['query' => $sku], 'marker' => $sku];
            case 'get_product':
                return ['input' => ['product_id' => $this->product($tenantId, $sku)], 'marker' => $sku];
            case 'get_stock_levels':
                $productId = $this->product($tenantId, $sku);
                $this->stock($tenantId, $productId, '3.'.$variant.'01');

                return ['input' => ['product_ids' => [$productId]], 'marker' => '3.'.$variant.'01'];
            case 'list_low_stock':
                $productId = $this->product($tenantId, $sku);
                $this->stock($tenantId, $productId, '2.'.$variant.'01');
                $locationId = $this->locationOf($tenantId);
                $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn () => $this->app->make(LowStockMonitor::class)->setThreshold($locationId, $productId, '10.000'));

                return ['input' => [], 'marker' => '2.'.$variant.'01'];
            case 'sales_summary':
                $gross = 910000 + $variant;
                $this->sale($tenantId, '2026-12-10 11:00:00', $gross);

                return ['input' => ['from' => '2026-12-09', 'to' => '2026-12-11'], 'marker' => (string) $gross];
        }

        $this->fail("The tool [{$tool}] has no scenario in RegisteredToolsTest::scenario(); a tool cannot be registered without its generated tests.");
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function runTool(string $tool, int $userId, int $tenantId, array $input): ToolResult
    {
        return $this->app->make(ToolRunner::class)->run(new Principal($userId, $tenantId), $tool, $input);
    }

    private function encoded(ToolResult $result): string
    {
        return (string) json_encode($result->toArray());
    }

    public function test_every_built_in_tool_is_registered_with_a_scenario(): void
    {
        $registry = $this->app->make(ToolRegistry::class);
        [$tenantId] = $this->tenantWithMember();

        $this->assertSame(
            $registry->names(),
            collect(BuiltInTools::all())->map(static fn (string $tool): string => $tool::definition()->name)->sort()->values()->all(),
        );

        foreach ($registry->names() as $name) {
            $this->assertNotSame('', $this->scenario($name, $tenantId, 1)['marker']);
        }
    }

    #[DataProvider('tools')]
    public function test_the_definition_references_declared_flags_and_permissions(string $tool): void
    {
        $definition = $this->app->make(ToolRegistry::class)->definition($tool);

        $this->assertNotNull($definition);
        $this->assertTrue($this->app->make(FeatureFlags::class)->defined($definition->flag));

        foreach ($definition->permissions as $permission) {
            $this->assertTrue($this->app->make(TenantPermissions::class)->defined($permission), $permission);
        }
    }

    #[DataProvider('tools')]
    public function test_the_tool_returns_the_data_of_its_own_tenant(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $seed = $this->scenario($tool, $tenantId, 1);

        $result = $this->runTool($tool, $user->id, $tenantId, $seed['input']);

        $this->assertSame(ToolOutcome::Ok, $result->outcome, (string) $result->reason);
        $this->assertStringContainsString($seed['marker'], $this->encoded($result));
    }

    #[DataProvider('tools')]
    public function test_the_tool_never_returns_the_data_of_another_tenant(string $tool): void
    {
        [$ownTenant, $user] = $this->tenantWithMember();
        [$otherTenant] = $this->tenantWithMember();
        $own = $this->scenario($tool, $ownTenant, 1);
        $other = $this->scenario($tool, $otherTenant, 2);

        $withOwnInput = $this->runTool($tool, $user->id, $ownTenant, $own['input']);
        $withForeignInput = $this->runTool($tool, $user->id, $ownTenant, $other['input']);

        $this->assertStringNotContainsString($other['marker'], $this->encoded($withOwnInput));
        $this->assertSame(ToolOutcome::Ok, $withForeignInput->outcome);
        $this->assertStringNotContainsString($other['marker'], $this->encoded($withForeignInput));
    }

    #[DataProvider('tools')]
    public function test_the_tool_is_denied_without_its_permission(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember(null);
        $seed = $this->scenario($tool, $tenantId, 1);

        $result = $this->runTool($tool, $user->id, $tenantId, $seed['input']);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertStringNotContainsString($seed['marker'], $this->encoded($result));
    }

    #[DataProvider('tools')]
    public function test_taking_the_permission_away_applies_to_the_next_call(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $seed = $this->scenario($tool, $tenantId, 1);

        $before = $this->runTool($tool, $user->id, $tenantId, $seed['input']);
        DB::table('core_model_has_roles')->where('model_id', $user->id)->where('tenant_id', $tenantId)->delete();
        $after = $this->runTool($tool, $user->id, $tenantId, $seed['input']);

        $this->assertSame(ToolOutcome::Ok, $before->outcome);
        $this->assertSame(ToolOutcome::Denied, $after->outcome);
    }

    #[DataProvider('tools')]
    public function test_the_tool_is_closed_by_the_flag_and_the_package(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        [$withoutAiTenant, $withoutAiUser] = $this->tenantWithMember(withAi: false);
        $seed = $this->scenario($tool, $tenantId, 1);
        $withoutAiSeed = $this->scenario($tool, $withoutAiTenant, 1);

        $withoutPackage = $this->runTool($tool, $withoutAiUser->id, $withoutAiTenant, $withoutAiSeed['input']);
        $this->disableFeature('ai.tools');
        $withoutFlag = $this->runTool($tool, $user->id, $tenantId, $seed['input']);

        $this->assertSame('module_not_entitled', $withoutPackage->reason);
        $this->assertSame('feature_disabled', $withoutFlag->reason);
        $this->assertStringNotContainsString($seed['marker'], $this->encoded($withoutFlag));
    }

    #[DataProvider('tools')]
    public function test_the_tool_returns_only_allowlisted_fields_within_its_row_cap(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $definition = $this->app->make(ToolRegistry::class)->definition($tool);
        $seed = $this->scenario($tool, $tenantId, 1);

        $result = $this->runTool($tool, $user->id, $tenantId, $seed['input']);

        $this->assertNotNull($definition);
        $this->assertNotSame([], $result->rows);
        $this->assertLessThanOrEqual($definition->maxRows, count($result->rows));

        foreach ([...$result->rows, $result->summary] as $fields) {
            $this->assertSame([], array_values(array_diff(array_keys($fields), $definition->outputFields)));
        }
    }

    #[DataProvider('tools')]
    public function test_the_tool_rejects_a_tenant_identifier_and_unknown_fields(string $tool): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $seed = $this->scenario($tool, $tenantId, 1);

        $result = $this->runTool($tool, $user->id, $tenantId, [...$seed['input'], 'tenant_id' => $tenantId + 1]);

        $this->assertSame(ToolOutcome::Invalid, $result->outcome);
        $this->assertSame(['tenant_id'], $result->invalidFields);
    }

    public function test_each_tool_asks_for_its_own_permission(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Accountant);
        $product = $this->scenario('get_product', $tenantId, 1);
        $sales = $this->scenario('sales_summary', $tenantId, 1);

        $this->assertSame(ToolOutcome::Denied, $this->runTool('get_product', $user->id, $tenantId, $product['input'])->outcome);
        $this->assertSame(ToolOutcome::Ok, $this->runTool('sales_summary', $user->id, $tenantId, $sales['input'])->outcome);
    }
}
