<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class FeedProfilesHttpTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-selection-'.$this->tenantId]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $name = 'Main feed'): array
    {
        return [
            'name' => $name,
            'locale' => 'hu',
            'currency_code' => 'HUF',
            'link_template' => 'https://shop.example.com/p/{sku}',
            'image_template' => 'https://cdn.example.com/i/{sku}.jpg',
            'only_in_stock' => true,
        ];
    }

    public function test_an_owner_creates_lists_rotates_disables_and_deletes_a_feed(): void
    {
        $created = $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.store'), $this->payload())
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');
        $id = $created->json('id');
        $url = $created->json('url');

        $this->get($url)->assertOk();

        $this->actingAs($this->owner)->getJson(route('channels.feeds.index'))
            ->assertOk()
            ->assertJsonPath('profiles.0.name', 'Main feed')
            ->assertJsonPath('profiles.0.enabled', true)
            ->assertJsonPath('can_manage', true)
            ->assertJsonMissingPath('profiles.0.token_hash')
            ->assertJsonMissingPath('profiles.0.url');

        $rotated = $this->actingAs($this->owner)->postJson(route('channels.feeds.rotate', $id))->assertOk()->json('url');
        $this->get($url)->assertNotFound();
        $this->get($rotated)->assertOk();

        $this->actingAs($this->owner)->postJson(route('channels.feeds.disable', $id))->assertOk();
        $this->get($rotated)->assertNotFound();

        $this->actingAs($this->owner)->postJson(route('channels.feeds.enable', $id))->assertOk();
        $this->get($rotated)->assertOk();

        $this->actingAs($this->owner)->deleteJson(route('channels.feeds.destroy', $id))->assertOk();
        $this->assertSame(0, FeedProfile::query()->count());
    }

    public function test_the_inertia_page_lists_profiles_without_any_address(): void
    {
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->assertCreated();

        $this->actingAs($this->owner)->get(route('channels.feeds.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('channels/feeds/Index')
                ->where('profiles.0.name', 'Main feed')
                ->where('limit', 10)
                ->missing('profiles.0.token_hash'));
    }

    public function test_creating_from_the_page_redirects_back_to_the_list_without_errors(): void
    {
        $this->actingAs($this->owner)
            ->post(route('channels.feeds.store'), $this->payload())
            ->assertRedirect(route('channels.feeds.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, FeedProfile::query()->count());
    }

    public function test_invalid_input_is_a_422_with_a_reason(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.store'), ['link_template' => 'http://x.example/{sku}'] + $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_template');

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.store'), ['name' => ''] + $this->payload())
            ->assertUnprocessable();

        $this->assertSame(0, FeedProfile::query()->count());
    }

    public function test_creating_and_rotating_and_deleting_need_a_confirmed_password(): void
    {
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->assertCreated();
        $id = FeedProfile::query()->value('id');
        $this->flushSession();
        $this->withSession(['core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-selection-'.$this->tenantId]]);

        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload('Other'))->assertStatus(423);
        $this->actingAs($this->owner)->postJson(route('channels.feeds.rotate', $id))->assertStatus(423);
        $this->actingAs($this->owner)->deleteJson(route('channels.feeds.destroy', $id))->assertStatus(423);
        $this->assertSame(1, FeedProfile::query()->count());
    }

    public function test_a_manager_can_view_but_not_change_and_a_cashier_cannot_view(): void
    {
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->assertCreated();
        $id = FeedProfile::query()->value('id');
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);

        $this->actingAs($manager)->getJson(route('channels.feeds.index'))
            ->assertOk()
            ->assertJsonPath('can_manage', false);
        $this->actingAs($manager)->postJson(route('channels.feeds.store'), $this->payload('Other'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('channels.feeds.rotate', $id))->assertForbidden();
        $this->actingAs($manager)->postJson(route('channels.feeds.disable', $id))->assertForbidden();
        $this->actingAs($manager)->deleteJson(route('channels.feeds.destroy', $id))->assertForbidden();

        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('channels.feeds.index'))->assertForbidden();
    }

    public function test_a_disabled_flag_hides_the_pages(): void
    {
        $this->disableFeature('channels.feeds');

        $this->actingAs($this->owner)->getJson(route('channels.feeds.index'))->assertNotFound();
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->assertNotFound();
    }

    public function test_another_tenant_cannot_reach_a_profile(): void
    {
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->assertCreated();
        $id = FeedProfile::query()->value('id');
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $otherTenant, 'key' => 'feeds-selection-'.$otherTenant]]);

        $this->actingAs($otherOwner)->getJson(route('channels.feeds.index'))->assertOk()->assertJsonCount(0, 'profiles');
        $this->actingAs($otherOwner)->postJson(route('channels.feeds.rotate', $id))->assertNotFound();
        $this->actingAs($otherOwner)->postJson(route('channels.feeds.disable', $id))->assertNotFound();
        $this->actingAs($otherOwner)->deleteJson(route('channels.feeds.destroy', $id))->assertNotFound();

        $this->assertTrue(FeedProfile::query()->withoutGlobalScopes()->whereKey($id)->where('enabled', true)->exists());
    }

    public function test_no_audit_entry_or_stored_value_contains_the_feed_address(): void
    {
        $url = (string) $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $this->payload())->json('url');
        $token = basename(substr($url, 0, -4));

        $this->assertSame(0, DB::table('core_audit_logs')->where('context', 'like', '%'.$token.'%')->count());
        $this->assertSame(0, DB::table('channels_feed_profiles')->where('token_hash', $token)->count());
    }
}
