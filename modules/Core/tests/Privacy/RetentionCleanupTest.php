<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RetentionCleanupTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Retention Store']);
    }

    public function test_read_notifications_are_deleted_after_their_window(): void
    {
        $old = $this->notification(readAt: CarbonImmutable::now()->subDays(100), createdAt: CarbonImmutable::now()->subDays(101));
        $recent = $this->notification(readAt: CarbonImmutable::now()->subDays(5), createdAt: CarbonImmutable::now()->subDays(10));
        $unread = $this->notification(readAt: null, createdAt: CarbonImmutable::now()->subDays(100));

        $this->assertSame(0, Artisan::call('ft:notifications:prune'));

        $this->assertSame(0, DB::table('core_notifications')->where('id', $old)->count());
        $this->assertSame(1, DB::table('core_notifications')->where('id', $recent)->count());
        $this->assertSame(1, DB::table('core_notifications')->where('id', $unread)->count());
    }

    public function test_unread_notifications_are_deleted_after_the_longer_window(): void
    {
        $stale = $this->notification(readAt: null, createdAt: CarbonImmutable::now()->subDays(400));
        $fresh = $this->notification(readAt: null, createdAt: CarbonImmutable::now()->subDays(200));

        Artisan::call('ft:notifications:prune');

        $this->assertSame(0, DB::table('core_notifications')->where('id', $stale)->count());
        $this->assertSame(1, DB::table('core_notifications')->where('id', $fresh)->count());
    }

    public function test_the_notification_dry_run_deletes_nothing(): void
    {
        $this->notification(readAt: CarbonImmutable::now()->subDays(100), createdAt: CarbonImmutable::now()->subDays(101));

        $this->assertSame(0, Artisan::call('ft:notifications:prune', ['--dry-run' => true]));
        $this->assertStringContainsString('Would delete 1 notifications', Artisan::output());
        $this->assertSame(1, DB::table('core_notifications')->count());
    }

    public function test_disabling_both_notification_windows_disables_the_command(): void
    {
        $this->notification(readAt: CarbonImmutable::now()->subDays(900), createdAt: CarbonImmutable::now()->subDays(900));

        $this->assertSame(0, Artisan::call('ft:notifications:prune', ['--read-days' => 0, '--unread-days' => 0]));
        $this->assertStringContainsString('Notification retention is disabled.', Artisan::output());
        $this->assertSame(1, DB::table('core_notifications')->count());
    }

    public function test_expired_and_long_accepted_invitations_are_deleted(): void
    {
        $expired = $this->invitation(expiresAt: CarbonImmutable::now()->subDays(40), acceptedAt: null);
        $recentlyExpired = $this->invitation(expiresAt: CarbonImmutable::now()->subDays(5), acceptedAt: null);
        $open = $this->invitation(expiresAt: CarbonImmutable::now()->addDays(5), acceptedAt: null);
        $acceptedLongAgo = $this->invitation(expiresAt: CarbonImmutable::now()->addDays(60), acceptedAt: CarbonImmutable::now()->subDays(45));
        $acceptedRecently = $this->invitation(expiresAt: CarbonImmutable::now()->addDays(60), acceptedAt: CarbonImmutable::now()->subDays(3));

        $this->assertSame(0, Artisan::call('ft:invitations:prune'));

        $remaining = DB::table('core_tenant_invitations')->pluck('id')->all();

        $this->assertNotContains($expired, $remaining);
        $this->assertNotContains($acceptedLongAgo, $remaining);
        $this->assertContains($recentlyExpired, $remaining);
        $this->assertContains($open, $remaining);
        $this->assertContains($acceptedRecently, $remaining);
    }

    public function test_the_invitation_window_can_be_overridden_and_disabled(): void
    {
        $this->invitation(expiresAt: CarbonImmutable::now()->subDays(5), acceptedAt: null);

        $this->assertSame(0, Artisan::call('ft:invitations:prune', ['--days' => 0]));
        $this->assertStringContainsString('Invitation retention is disabled.', Artisan::output());
        $this->assertSame(1, DB::table('core_tenant_invitations')->count());

        Artisan::call('ft:invitations:prune', ['--days' => 1, '--dry-run' => true]);
        $this->assertStringContainsString('Would delete 1 invitations', Artisan::output());

        Artisan::call('ft:invitations:prune', ['--days' => 1]);
        $this->assertSame(0, DB::table('core_tenant_invitations')->count());
    }

    private function notification(?CarbonImmutable $readAt, CarbonImmutable $createdAt): string
    {
        $id = (string) Str::uuid();

        DB::table('core_notifications')->insert([
            'id' => $id,
            'tenant_id' => $this->tenant->id,
            'type' => 'test.notification',
            'notifiable_type' => 'user',
            'notifiable_id' => 1,
            'data' => '{}',
            'read_at' => $readAt?->format('Y-m-d H:i:s'),
            'created_at' => $createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $createdAt->format('Y-m-d H:i:s'),
        ]);

        return $id;
    }

    private function invitation(CarbonImmutable $expiresAt, ?CarbonImmutable $acceptedAt): int
    {
        return (int) DB::table('core_tenant_invitations')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'email' => Str::random(8).'@example.test',
            'role' => 'cashier',
            'token_hash' => hash('sha256', Str::random(32)),
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'accepted_at' => $acceptedAt?->format('Y-m-d H:i:s'),
            'created_at' => $expiresAt->format('Y-m-d H:i:s'),
            'updated_at' => $expiresAt->format('Y-m-d H:i:s'),
        ]);
    }
}
