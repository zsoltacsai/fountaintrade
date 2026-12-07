<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Notifications\NotificationInbox;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\CoreNotification;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class NotificationCenterPageTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $selectionKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.notifications');
        $this->tenant = Tenant::create(['name' => 'Notify Store']);
        $this->selectionKey = $this->actAsTenant($this->tenant);
    }

    public function test_a_member_sees_only_their_own_notifications_of_the_current_tenant(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->joinTenant($foreign, $owner, SystemRole::Owner);

        $this->notify($owner, 'Mine', 'For the owner');
        $this->notify($cashier, 'Not mine', 'For the cashier');
        $this->notify($owner, 'Other workspace', 'Foreign body', tenant: $foreign);

        $this->actingAs($owner)
            ->get(route('core.notifications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/Notifications')
                ->has('notifications', 1)
                ->where('notifications.0.title', 'Mine')
                ->where('notifications.0.read', false)
                ->where('unread', 1)
                ->where('filter', 'all')
                ->where('hasMore', false));

        $this->actingAs($owner)
            ->getJson(route('core.notifications.index'))
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonMissing(['title' => 'Not mine'])
            ->assertJsonMissing(['title' => 'Other workspace']);
    }

    public function test_the_unread_filter_hides_read_notifications_and_pages_are_cut(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        for ($index = 1; $index <= 22; $index++) {
            $this->notify($owner, 'Item '.$index, 'Body');
        }

        CoreNotification::query()->withoutGlobalScopes()->where('notifiable_id', $owner->id)->firstOrFail()->markAsRead();

        $this->actingAs($owner);

        $this->getJson(route('core.notifications.index'))
            ->assertJsonCount(20, 'notifications')
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('unread', 21);
        $this->getJson(route('core.notifications.index', ['page' => 2]))
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('has_more', false);
        $this->getJson(route('core.notifications.index', ['filter' => 'unread', 'page' => 2]))
            ->assertJsonCount(1, 'notifications');
        $this->get(route('core.notifications.index', ['filter' => 'unread']))
            ->assertInertia(fn (Assert $page) => $page->where('filter', 'unread')->where('unread', 21));
    }

    public function test_a_notification_is_marked_read_by_its_owner_only(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $mine = $this->notify($owner, 'Mine', 'Body');
        $theirs = $this->notify($cashier, 'Theirs', 'Body');

        $this->actingAs($cashier)
            ->patchJson(route('core.notifications.read', ['notification' => $mine->id]))
            ->assertNotFound();
        $this->assertNull($this->row($mine->id)->read_at);

        $this->actingAs($owner)
            ->patchJson(route('core.notifications.read', ['notification' => $mine->id]))
            ->assertOk()
            ->assertJsonPath('unread', 0);
        $this->assertNotNull($this->row($mine->id)->read_at);
        $this->assertNull($this->row($theirs->id)->read_at);

        $second = $this->notify($owner, 'Second', 'Body');

        $this->actingAs($owner)
            ->withHeaders(['X-Inertia' => 'true', 'X-Tenant-Selection' => $this->selectionKey])
            ->patch(route('core.notifications.read', ['notification' => $second->id]))
            ->assertRedirect();
        $this->assertNotNull($this->row($second->id)->read_at);
    }

    public function test_the_bell_counter_is_fresh_on_the_page_the_read_redirect_returns_to(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $first = $this->notify($owner, 'First', 'Body');
        $this->notify($owner, 'Second', 'Body');
        $headers = ['X-Tenant-Selection' => $this->selectionKey];

        $this->actingAs($owner)
            ->withHeaders($headers)
            ->get(route('core.notifications.index'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 2));

        $this->actingAs($owner)
            ->withHeaders($headers + ['X-Inertia' => 'true'])
            ->patch(route('core.notifications.read', ['notification' => $first->id]))
            ->assertRedirect();

        $this->actingAs($owner)
            ->withHeaders($headers)
            ->withoutHeader('X-Inertia')
            ->get(route('core.notifications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('unreadNotifications', 1)
                ->where('unread', 1));
    }

    public function test_a_malformed_notification_identifier_is_not_found(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.notifications.read', ['notification' => 'not-a-uuid']))
            ->assertNotFound();
    }

    public function test_a_notification_of_another_tenant_cannot_be_marked_read(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->joinTenant($foreign, $owner, SystemRole::Owner);
        $other = $this->notify($owner, 'Other workspace', 'Body', tenant: $foreign);

        $this->actingAs($owner)
            ->patchJson(route('core.notifications.read', ['notification' => $other->id]))
            ->assertNotFound();

        $this->assertNull($this->row($other->id)->read_at);
    }

    public function test_mark_all_read_touches_only_the_users_notifications_in_the_current_tenant(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->joinTenant($foreign, $owner, SystemRole::Owner);
        $this->notify($owner, 'One', 'Body');
        $this->notify($owner, 'Two', 'Body');
        $theirs = $this->notify($cashier, 'Theirs', 'Body');
        $other = $this->notify($owner, 'Other workspace', 'Body', tenant: $foreign);

        $this->actingAs($owner)
            ->postJson(route('core.notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('marked', 2)
            ->assertJsonPath('unread', 0);

        $this->assertNull($this->row($theirs->id)->read_at);
        $this->assertNull($this->row($other->id)->read_at);
    }

    public function test_the_bell_counter_is_shared_per_user_and_only_while_the_flag_is_on(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $this->notify($owner, 'One', 'Body');
        $this->notify($owner, 'Two', 'Body');
        $this->notify($cashier, 'Theirs', 'Body');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 2));
        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 1));

        $this->disableFeature('core.notifications');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 0));
    }

    public function test_the_bell_counter_is_zero_on_a_page_without_a_tenant_context(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->joinTenant($foreign, $owner, SystemRole::Owner);
        $this->notify($owner, 'One', 'Body');
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->flushSession();

        $this->actingAs($owner)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 0));
    }

    public function test_the_inbox_is_empty_without_a_tenant_context(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->notify($owner, 'One', 'Body');
        $this->app->make(ManagesTenantContext::class)->clear();

        $inbox = $this->app->make(NotificationInbox::class);

        $this->assertSame(0, $inbox->unreadCount($owner));
        $this->assertSame([], $inbox->page($owner)->items);
        $this->assertFalse($inbox->markRead($owner, '00000000-0000-4000-8000-000000000000'));
        $this->assertSame(0, $inbox->markAllRead($owner));
    }

    public function test_only_internal_paths_survive_as_notification_links(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $links = [
            '/app/members' => '/app/members',
            '/app/audit?page=2' => '/app/audit?page=2',
            'https://evil.example/phish' => null,
            '//evil.example/phish' => null,
            '/\\evil.example' => null,
            'javascript:alert(1)' => null,
            '/app/<script>' => null,
        ];

        foreach (array_keys($links) as $link) {
            $this->notify($owner, 'Link '.$link, 'Body', url: $link);
        }

        $items = $this->app->make(NotificationInbox::class)->page($owner, 1, 50)->items;

        $this->assertCount(count($links), $items);

        foreach ($items as $item) {
            $source = substr($item->title, strlen('Link '));
            $this->assertSame($links[$source], $item->url, "Link [{$source}] was not sanitised as expected.");
        }
    }

    public function test_the_welcome_notification_is_listed_with_the_public_brand(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner, ['locale' => 'en']);
        $this->app->make(NotificationCenter::class)->send($owner, new TenantWelcomeNotification('Notify Store'), $this->tenant->id);

        $this->actingAs($owner)
            ->getJson(route('core.notifications.index'))
            ->assertJsonPath('notifications.0.title', 'Welcome to Vendolum')
            ->assertJsonPath('notifications.0.url', null);
    }

    public function test_invalid_filters_are_rejected_and_the_page_is_gone_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->getJson(route('core.notifications.index', ['filter' => 'spam']))->assertUnprocessable();
        $this->actingAs($owner)->getJson(route('core.notifications.index', ['page' => 0]))->assertUnprocessable();

        $this->disableFeature('core.notifications');

        $this->actingAs($owner)->getJson(route('core.notifications.index'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.notifications.read-all'))->assertNotFound();
    }

    private function row(string $id): CoreNotification
    {
        return CoreNotification::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function notify(User $recipient, string $title, string $body, ?string $url = null, ?Tenant $tenant = null): CoreNotification
    {
        $notification = new class($title, $body, $url) extends Notification
        {
            public function __construct(private readonly string $title, private readonly string $body, private readonly ?string $url) {}

            /**
             * @return list<string>
             */
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            /**
             * @return array<string, string>
             */
            public function toArray(object $notifiable): array
            {
                return ['title' => $this->title, 'body' => $this->body] + ($this->url === null ? [] : ['url' => $this->url]);
            }
        };

        $tenant ??= $this->tenant;
        $existing = CoreNotification::query()->withoutGlobalScopes()->pluck('id')->all();

        $this->app->make(NotificationCenter::class)->send($recipient, $notification, $tenant->id);

        return CoreNotification::query()
            ->withoutGlobalScopes()
            ->whereNotIn('id', $existing)
            ->firstOrFail();
    }
}
