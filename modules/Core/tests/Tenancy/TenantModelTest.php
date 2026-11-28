<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\CurrentTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class TenantModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenants_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertTrue(Schema::hasColumns('tenants', [
            'id',
            'name',
            'slug',
            'country_code',
            'currency_code',
            'status',
            'settings',
            'secrets',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));
    }

    public function test_tenant_uses_safe_defaults_and_generates_unique_slugs(): void
    {
        $first = Tenant::create(['name' => 'Árvíztűrő Kisbolt']);
        $second = Tenant::create(['name' => 'Árvíztűrő Kisbolt']);
        $explicit = Tenant::create([
            'name' => 'Austrian Shop',
            'slug' => 'austrian-shop',
            'country_code' => 'AT',
            'currency_code' => 'EUR',
            'status' => TenantStatus::Trial,
            'settings' => ['pos' => ['sale_sound' => ['enabled' => true]]],
        ]);

        $this->assertSame('arvizturo-kisbolt', $first->slug);
        $this->assertSame('arvizturo-kisbolt-2', $second->slug);
        $this->assertSame('HU', $first->country_code);
        $this->assertSame('HUF', $first->currency_code);
        $this->assertSame(TenantStatus::Active, $first->status);

        $this->assertSame('austrian-shop', $explicit->slug);
        $this->assertSame('AT', $explicit->country_code);
        $this->assertSame('EUR', $explicit->currency_code);
        $this->assertSame(TenantStatus::Trial, $explicit->status);
        $this->assertSame(['pos' => ['sale_sound' => ['enabled' => true]]], $explicit->settings);

        $first->delete();
        $third = Tenant::create(['name' => 'Árvíztűrő Kisbolt']);
        $this->assertSame('arvizturo-kisbolt-3', $third->slug);
    }

    public function test_tenant_secrets_are_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $tenant = Tenant::create(['name' => 'Secret Shop']);
        $tenant->setSecret('szamlazz_agent_key', 'super-secret-agent-key-999');
        $tenant->save();

        $raw = DB::table('tenants')->where('id', $tenant->id)->value('secrets');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('super-secret-agent-key-999', $raw);

        $fresh = $tenant->fresh();
        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->hasSecret('szamlazz_agent_key'));
        $this->assertSame('super-secret-agent-key-999', $fresh->secret('szamlazz_agent_key'));

        $serialized = $fresh->toArray();
        $this->assertArrayNotHasKey('secrets', $serialized);
        $this->assertStringNotContainsString('super-secret-agent-key-999', $fresh->toJson());

        $massAssigned = Tenant::create([
            'name' => 'Mass Assign Check',
            'secrets' => ['szamlazz_agent_key' => 'injected'],
        ]);
        $this->assertFalse($massAssigned->hasSecret('szamlazz_agent_key'));

        $fresh->forgetSecret('szamlazz_agent_key');
        $fresh->save();
        $this->assertFalse($fresh->fresh()?->hasSecret('szamlazz_agent_key'));
    }

    public function test_tenant_context_resolves_from_container_and_checks_soft_deleted_tenants(): void
    {
        $context = $this->app->make(TenantContext::class);
        $manager = $this->app->make(ManagesTenantContext::class);

        $this->assertInstanceOf(CurrentTenantContext::class, $context);
        $this->assertSame($context, $manager);
        $this->assertNull($context->currentTenantId());
        $this->assertFalse($context->exists(''));
        $this->assertFalse($context->exists('abc'));
        $this->assertFalse($context->exists('999999'));

        $active = Tenant::create(['name' => 'Active Tenant']);
        $suspended = Tenant::create(['name' => 'Suspended Tenant', 'status' => TenantStatus::Suspended]);

        $this->assertTrue($context->exists((string) $active->id));
        $this->assertTrue($context->exists((string) $suspended->id));

        $active->delete();
        $this->assertFalse($context->exists((string) $active->id));

        $active->restore();
        $this->assertTrue($context->exists((string) $active->id));
    }

    public function test_run_as_nests_and_restores_context_even_after_an_exception(): void
    {
        $manager = $this->app->make(ManagesTenantContext::class);
        $context = $this->app->make(TenantContext::class);

        $manager->set('10');
        $this->assertSame('10', $context->currentTenantId());

        $result = $manager->runAs('20', function () use ($context, $manager): string {
            $this->assertSame('20', $context->currentTenantId());

            try {
                $manager->runAs('30', function () use ($context): never {
                    $this->assertSame('30', $context->currentTenantId());

                    throw new RuntimeException('boom');
                });
            } catch (RuntimeException) {
            }

            $this->assertSame('20', $context->currentTenantId());

            return 'ok';
        });

        $this->assertSame('ok', $result);
        $this->assertSame('10', $context->currentTenantId());

        $manager->clear();
        $this->assertNull($context->currentTenantId());
    }
}
