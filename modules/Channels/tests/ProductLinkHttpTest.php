<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Models\User;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\LinkWizardRunner;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProductLinkHttpTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareConnections(new StoreScenario(products: [
            new RemoteProduct('r1', null, 'SKU-A', 'Shop A', false, null),
            new RemoteProduct('r2', null, 'NEW', 'Shop new', false, null),
        ]));
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        Queue::fake();
    }

    public function test_the_wizard_flow_over_http(): void
    {
        $this->catalogProduct($this->tenantId, 'SKU-A');
        $target = $this->catalogProduct($this->tenantId, 'TARGET');
        $base = fn (string $path): string => '/app/channels/connections/'.$this->connectionId.'/'.$path;

        $started = $this->actingAs($this->owner)->postJson($base('wizard/start'))->assertStatus(202)->assertJsonPath('run.status', 'running');
        $runId = $started->json('run.id');
        $runner = $this->app->make(LinkWizardRunner::class);

        while ($runner->processPage($runId)->more) {
        }

        $this->actingAs($this->owner)->getJson($base('wizard?bucket=matched'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('run.status', 'ready')
            ->assertJsonPath('run.summary.matched', 1)
            ->assertJsonCount(1, 'candidates');

        $this->actingAs($this->owner)->getJson($base('links/products?term=TARGET'))->assertOk()->assertJsonPath('products.0.id', $target);

        $this->actingAs($this->owner)->postJson($base("wizard/{$runId}/approve"), [])->assertOk()->assertJsonPath('linked', 1);

        $shopOnly = $this->actingAs($this->owner)->getJson($base('wizard?bucket=shop_only'))->json('candidates.0.id');
        $this->actingAs($this->owner)->postJson($base("wizard/{$runId}/candidates/{$shopOnly}/link"), ['product_id' => $target])->assertOk();
        $this->assertSame(2, ProductLink::query()->count());

        $this->actingAs($this->owner)->postJson($base("wizard/{$runId}/close"))->assertOk()->assertJsonPath('run.status', 'closed');

        $this->actingAs($this->owner)->getJson($base('links'))->assertOk()->assertJsonPath('total', 2);
        $this->actingAs($this->owner)->getJson($base('links?status=linked&term=TARGET'))->assertOk()->assertJsonPath('total', 1);
    }

    public function test_a_second_link_to_the_same_product_is_a_422_link_conflict(): void
    {
        $product = $this->catalogProduct($this->tenantId, 'TARGET');
        $base = '/app/channels/connections/'.$this->connectionId.'/';
        $runId = $this->actingAs($this->owner)->postJson($base.'wizard/start')->json('run.id');
        $runner = $this->app->make(LinkWizardRunner::class);

        while ($runner->processPage($runId)->more) {
        }

        $candidates = $this->actingAs($this->owner)->getJson($base.'wizard?bucket=shop_only')->json('candidates');
        $this->actingAs($this->owner)->postJson($base."wizard/{$runId}/candidates/{$candidates[0]['id']}/link", ['product_id' => $product])->assertOk();
        $this->actingAs($this->owner)->postJson($base."wizard/{$runId}/candidates/{$candidates[1]['id']}/link", ['product_id' => $product])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'link_conflict');
    }

    public function test_roles_without_the_links_permission_cannot_change_anything(): void
    {
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $base = '/app/channels/connections/'.$this->connectionId.'/';

        $this->actingAs($cashier)->postJson($base.'wizard/start')->assertForbidden();
        $this->actingAs($cashier)->getJson($base.'links')->assertForbidden();
        $this->actingAs($cashier)->postJson($base.'links/exclude', ['product_id' => 1])->assertForbidden();
        $this->assertSame(0, ProductLink::query()->count());
    }

    public function test_validation_bounds_the_inputs(): void
    {
        $base = '/app/channels/connections/'.$this->connectionId.'/';

        $this->actingAs($this->owner)->postJson($base.'wizard/1/approve', ['candidate_ids' => range(1, 1001)])->assertUnprocessable();
        $this->actingAs($this->owner)->getJson($base.'links/products?term='.str_repeat('x', 101))->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($base.'links/exclude', ['product_id' => 'x'])->assertUnprocessable();
    }
}
