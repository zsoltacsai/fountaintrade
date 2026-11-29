<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\TenantSelector;
use FountainTrade\Core\Tests\Tenancy\Fixtures\TenantScopedCategory;
use FountainTrade\Core\Tests\Tenancy\Fixtures\TenantScopedNote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;
use Throwable;

final class BelongsToTenantTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('core_test_tenant_notes');
        Schema::dropIfExists('core_test_tenant_categories');

        Schema::create('core_test_tenant_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });

        Schema::create('core_test_tenant_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('title');
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });

        Route::middleware(['web', 'auth'])->prefix('/_test/tenancy')->group(function (): void {
            Route::get('/notes', fn (): array => [
                'notes' => TenantScopedNote::query()->orderBy('id')->pluck('title')->all(),
            ]);

            Route::post('/notes', function (Request $request): array {
                $validated = $request->validate(['title' => ['required', 'string', 'max:100']]);
                $note = TenantScopedNote::create($validated);

                return ['id' => $note->id, 'tenant_id' => $note->tenant_id, 'title' => $note->title];
            });

            Route::get('/notes/{note}', fn (TenantScopedNote $note): array => [
                'id' => $note->id,
                'title' => $note->title,
            ]);

            Route::patch('/notes/{note}', function (Request $request, TenantScopedNote $note): array {
                $validated = $request->validate(['title' => ['required', 'string', 'max:100']]);
                $note->update($validated);

                return ['id' => $note->id, 'title' => $note->title];
            });

            Route::delete('/notes/{note}', function (TenantScopedNote $note): array {
                $note->delete();

                return ['deleted' => true];
            });
        });

        $this->app->make('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        Schema::dropIfExists('core_test_tenant_notes');
        Schema::dropIfExists('core_test_tenant_categories');
        Tenant::withTrashed()->forceDelete();
        User::query()->delete();

        parent::tearDown();
    }

    public function test_a_tenant_only_sees_its_own_records_and_automatically_fills_tenant_id(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);

        $noteA = TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create([
            'title' => 'Alpha secret',
            'tenant_id' => $tenantB->id,
        ]));

        $noteB = TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create([
            'title' => 'Beta secret',
        ]));

        $this->assertSame($tenantA->id, $noteA->tenant_id);
        $this->assertSame($tenantB->id, $noteB->tenant_id);

        $manager->set($tenantA->id);
        $this->assertSame(['Alpha secret'], TenantScopedNote::query()->pluck('title')->all());
        $this->assertNull(TenantScopedNote::query()->find($noteB->id));

        $manager->set($tenantB->id);
        $this->assertSame(['Beta secret'], TenantScopedNote::query()->pluck('title')->all());
        $this->assertNull(TenantScopedNote::query()->find($noteA->id));
    }

    public function test_querying_or_creating_without_active_tenant_context_throws_instead_of_leaking(): void
    {
        $tenant = Tenant::create(['name' => 'Isolated Tenant']);
        TenantScopedNote::forTenant($tenant, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Private']));

        $this->assertNull($this->app->make(TenantContext::class)->currentTenantId());

        try {
            TenantScopedNote::query()->get();
            $this->fail('Querying without a tenant context must throw MissingTenantContext.');
        } catch (MissingTenantContext) {
        }

        try {
            TenantScopedNote::create(['title' => 'Orphaned']);
            $this->fail('Creating without a tenant context must throw MissingTenantContext.');
        } catch (MissingTenantContext) {
        }

        $manual = new TenantScopedNote(['title' => 'Manual without context']);
        $manual->tenant_id = $tenant->id;

        $this->assertThrowsMissingTenantContext(static fn (): bool => $manual->save());
        $this->assertSame(1, TenantScopedNote::withoutTenantScope()->count());
    }

    public function test_cross_tenant_explicit_tenant_id_or_mutation_is_blocked(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);

        $noteB = TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'B record']));

        $manager->set($tenantA->id);

        $this->assertThrowsMissingTenantContext(static fn (): bool => $noteB->update(['title' => 'Hacked']));
        $this->assertThrowsMissingTenantContext(static fn (): ?bool => $noteB->delete());

        $this->assertSame('B record', TenantScopedNote::withoutTenantScope()->findOrFail($noteB->id)->title);

        $forged = new TenantScopedNote(['title' => 'Forged']);
        $forged->tenant_id = $tenantB->id;

        try {
            $forged->save();
            $this->fail('Creating a model for another tenant while a tenant context is active must throw.');
        } catch (MissingTenantContext) {
        }

        $noteA = TenantScopedNote::create(['title' => 'A record']);
        $noteA->tenant_id = $tenantB->id;

        try {
            $noteA->save();
            $this->fail('Reassigning tenant_id while a tenant context is active must throw.');
        } catch (MissingTenantContext) {
        }
    }

    public function test_without_tenant_scope_and_for_tenant_helpers_work_safely(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $manager = $this->app->make(ManagesTenantContext::class);

        TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'First']));
        TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Second']));

        $this->assertNull($this->app->make(TenantContext::class)->currentTenantId());
        $this->assertSame(['First', 'Second'], TenantScopedNote::withoutTenantScope()->orderBy('id')->pluck('title')->all());

        $manager->set($tenantA->id);

        $seenInside = [];

        try {
            TenantScopedNote::forTenant($tenantB, function () use (&$seenInside): void {
                $seenInside = TenantScopedNote::query()->pluck('title')->all();

                throw new RuntimeException('abort inside forTenant');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(['Second'], $seenInside);

        $this->assertSame((string) $tenantA->id, $this->app->make(TenantContext::class)->currentTenantId());
    }

    public function test_qualified_column_allows_joining_another_tenant_scoped_table(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);

        TenantScopedNote::forTenant($tenantA, function (): void {
            $category = TenantScopedCategory::create(['name' => 'Cat A']);
            TenantScopedNote::create(['title' => 'Note A', 'category_id' => $category->id]);
        });

        TenantScopedNote::forTenant($tenantB, function (): void {
            $category = TenantScopedCategory::create(['name' => 'Cat B']);
            TenantScopedNote::create(['title' => 'Note B', 'category_id' => $category->id]);
        });

        $joined = TenantScopedNote::forTenant($tenantA, fn (): array => TenantScopedNote::query()
            ->join('core_test_tenant_categories', 'core_test_tenant_categories.id', '=', 'core_test_tenant_notes.category_id')
            ->select('core_test_tenant_notes.title')
            ->pluck('core_test_tenant_notes.title')
            ->all());

        $this->assertSame(['Note A'], $joined);
    }

    public function test_http_endpoints_isolate_tenants_on_list_show_update_delete_and_create(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $user = User::factory()->create();

        $noteA = TenantScopedNote::forTenant($tenantA, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Alpha Note']));
        $noteB = TenantScopedNote::forTenant($tenantB, fn (): TenantScopedNote => TenantScopedNote::create(['title' => 'Beta Note']));

        $tenantA->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);
        $tenantB->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);
        $this->withSession([TenantSelector::SESSION_KEY => ['tenant_id' => $tenantA->id, 'key' => 'selection-a']]);

        $this->actingAs($user)
            ->getJson('/_test/tenancy/notes')
            ->assertOk()
            ->assertExactJson(['notes' => ['Alpha Note']])
            ->assertDontSee('Beta Note');

        $this->actingAs($user)->getJson('/_test/tenancy/notes/'.$noteA->id)->assertOk();
        $this->actingAs($user)->getJson('/_test/tenancy/notes/'.$noteB->id)->assertNotFound();

        $this->actingAs($user)
            ->patchJson('/_test/tenancy/notes/'.$noteB->id, ['title' => 'Tampered'])
            ->assertNotFound();

        $this->actingAs($user)
            ->deleteJson('/_test/tenancy/notes/'.$noteB->id)
            ->assertNotFound();

        $freshB = TenantScopedNote::withoutTenantScope()->find($noteB->id);
        $this->assertNotNull($freshB);
        $this->assertSame('Beta Note', $freshB->title);

        $this->actingAs($user)
            ->postJson('/_test/tenancy/notes', ['title' => 'Created By A', 'tenant_id' => $tenantB->id])
            ->assertOk()
            ->assertJsonPath('tenant_id', $tenantA->id)
            ->assertJsonPath('title', 'Created By A');

        $this->withSession([TenantSelector::SESSION_KEY => null]);

        $this->actingAs($user)->getJson('/_test/tenancy/notes')->assertStatus(500);
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function assertThrowsMissingTenantContext(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            $this->assertInstanceOf(MissingTenantContext::class, $exception);

            return;
        }

        $this->fail('Expected MissingTenantContext exception was not thrown.');
    }
}
