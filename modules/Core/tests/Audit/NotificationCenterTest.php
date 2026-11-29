<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Models\CoreNotification;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_container_resolves_the_notification_center_contract(): void
    {
        $center = $this->app->make(NotificationCenter::class);

        $this->assertInstanceOf(NotificationCenter::class, $center);
        $this->assertSame(CoreNotification::class, $center->notificationModel());
    }

    public function test_sending_without_a_tenant_context_is_rejected(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();
        $user = User::factory()->create();

        $this->expectException(MissingTenantContext::class);

        $this->app->make(NotificationCenter::class)->send($user, new TenantWelcomeNotification('Alpha Store'));
    }

    public function test_the_notification_is_stored_for_the_recipient_in_the_given_tenant(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $user = User::factory()->create(['locale' => 'en']);

        $this->app->make(NotificationCenter::class)->send($user, new TenantWelcomeNotification('Alpha Store'), $tenant->id);

        $row = DB::table('core_notifications')->where('notifiable_id', $user->id)->first();

        $this->assertNotNull($row);
        $this->assertSame($tenant->id, (int) $row->tenant_id);
        $this->assertSame($user->getMorphClass(), $row->notifiable_type);

        $data = json_decode((string) $row->data, true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame('Welcome to FountainTrade', $data['title'] ?? null);
    }
}
