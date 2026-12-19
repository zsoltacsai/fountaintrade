<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FeedProfilesTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private FeedProfiles $profiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.feeds');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->profiles = $this->app->make(FeedProfiles::class);
    }

    private function create(string $name = 'Main feed'): int
    {
        return $this->profiles->create($name, 'hu', 'huf', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg')->id;
    }

    public function test_the_feed_url_is_returned_once_and_only_its_hash_is_stored(): void
    {
        $created = $this->profiles->create('Main feed', 'hu', 'huf', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');

        $this->assertMatchesRegularExpression('#/feeds/channels/[a-f0-9]{48}\.xml$#', $created->url);
        $token = basename(substr($created->url, 0, -4));
        $profile = FeedProfile::query()->findOrFail($created->id);

        $this->assertSame(hash('sha256', $token), $profile->token_hash);
        $this->assertSame('HUF', $profile->currency_code);
        $this->assertStringNotContainsString($token, (string) json_encode($profile->toArray()));
        $this->assertStringNotContainsString($token, print_r($created, true));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'channels.feed.created')->count());
    }

    public function test_rotation_replaces_the_token_and_the_old_url_stops_working(): void
    {
        $created = $this->profiles->create('Main feed', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');
        $rotated = $this->profiles->rotate($created->id);

        $this->assertNotSame($created->url, $rotated->url);
        $this->get($created->url)->assertNotFound();
        $this->get($rotated->url)->assertOk();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'channels.feed.rotated')->count());
    }

    public function test_disabling_stops_the_feed_and_enabling_restores_it(): void
    {
        $created = $this->profiles->create('Main feed', 'en', 'EUR', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');

        $this->profiles->setEnabled($created->id, false);
        $this->get($created->url)->assertNotFound();

        $this->profiles->setEnabled($created->id, true);
        $this->get($created->url)->assertOk();
    }

    public function test_deleting_removes_the_profile_and_its_url(): void
    {
        $created = $this->profiles->create('Main feed', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');
        $this->profiles->delete($created->id);

        $this->assertSame(0, FeedProfile::query()->count());
        $this->get($created->url)->assertNotFound();
    }

    public function test_invalid_input_is_refused(): void
    {
        $cases = [
            'invalid_name' => ['  ', 'hu', 'HUF', 'https://a.example/{sku}', 'https://a.example/i.jpg'],
            'invalid_locale' => ['x', 'de', 'HUF', 'https://a.example/{sku}', 'https://a.example/i.jpg'],
            'invalid_currency' => ['x', 'hu', 'HU', 'https://a.example/{sku}', 'https://a.example/i.jpg'],
            'invalid_template' => ['x', 'hu', 'HUF', 'http://a.example/{sku}', 'https://a.example/i.jpg'],
        ];

        foreach ($cases as $reason => $arguments) {
            try {
                $this->profiles->create(...$arguments);
                $this->fail('Expected '.$reason);
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame($reason, $exception->reason());
            }
        }

        foreach (['https://a.example/page', 'https://a.example/{id}', "https://a.example/{sku}\nx"] as $link) {
            try {
                $this->profiles->create('x', 'hu', 'HUF', $link, 'https://a.example/i.jpg');
                $this->fail('Expected invalid_template');
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame('invalid_template', $exception->reason());
            }
        }

        $this->assertSame(0, FeedProfile::query()->count());
    }

    public function test_names_are_unique_per_tenant_and_the_count_is_capped(): void
    {
        $this->create('One');

        try {
            $this->create('One');
            $this->fail('Expected name_taken');
        } catch (InvalidFeedOperation $exception) {
            $this->assertSame('name_taken', $exception->reason());
        }

        for ($index = 2; $index <= FeedProfiles::LIMIT; $index++) {
            $this->create('Feed '.$index);
        }

        try {
            $this->create('Over');
            $this->fail('Expected profile_limit_reached');
        } catch (InvalidFeedOperation $exception) {
            $this->assertSame('profile_limit_reached', $exception->reason());
        }
    }

    public function test_a_disabled_flag_refuses_every_entry_point(): void
    {
        $id = $this->create();
        $this->disableFeature('channels.feeds');

        foreach ([
            fn () => $this->profiles->list(),
            fn () => $this->create('Other'),
            fn () => $this->profiles->rotate($id),
            fn () => $this->profiles->setEnabled($id, false),
            fn () => $this->profiles->delete($id),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected feature_disabled');
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame('feature_disabled', $exception->reason());
            }
        }

        $this->assertSame(1, FeedProfile::query()->count());
    }

    public function test_a_manager_may_view_but_not_manage(): void
    {
        $id = $this->create();
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Manager));

        $this->assertCount(1, $this->profiles->list());

        $this->expectException(AuthorizationException::class);
        $this->profiles->rotate($id);
    }

    public function test_a_cashier_cannot_even_list(): void
    {
        $this->create();
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));

        $this->expectException(AuthorizationException::class);
        $this->profiles->list();
    }

    public function test_another_tenant_cannot_see_or_touch_a_profile(): void
    {
        $id = $this->create();
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);

        $this->assertSame([], $this->profiles->list());

        foreach ([
            fn () => $this->profiles->rotate($id),
            fn () => $this->profiles->setEnabled($id, false),
            fn () => $this->profiles->delete($id),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected feed_not_found');
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame('feed_not_found', $exception->reason());
            }
        }

        $this->assertTrue(FeedProfile::query()->withoutGlobalScopes()->whereKey($id)->where('enabled', true)->exists());
    }

    public function test_the_same_name_may_exist_in_two_tenants(): void
    {
        $this->create('Shared');
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);

        $this->assertGreaterThan(0, $this->create('Shared'));
    }
}
