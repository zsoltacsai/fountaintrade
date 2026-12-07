<?php

declare(strict_types=1);

namespace Tests\Feature\Updates;

use App\Notifications\UpdateNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class UpdatesSyncTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/ft-sync-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0777, true);
        config(['updates.status_dir' => $this->directory, 'platform.admins' => ['admin@example.com']]);
        Cache::flush();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_a_new_release_is_announced_once(): void
    {
        $this->writeAvailable('2.1.0');

        $this->artisan('ft:updates:sync')->assertSuccessful();
        $this->artisan('ft:updates:sync')->assertSuccessful();

        Notification::assertSentOnDemandTimes(UpdateNotice::class, 1);
        Notification::assertSentOnDemand(UpdateNotice::class, fn (UpdateNotice $notice, array $channels, object $notifiable): bool => $notice->kind === 'available' && $notice->version === '2.1.0' && $notifiable->routes['mail'] === ['admin@example.com']);

        $this->writeAvailable('2.2.0');
        $this->artisan('ft:updates:sync')->assertSuccessful();

        Notification::assertSentOnDemandTimes(UpdateNotice::class, 2);
    }

    public function test_a_failed_update_is_announced_once(): void
    {
        file_put_contents($this->directory.'/current.json', json_encode([
            'schema' => 1,
            'last_result' => ['status' => 'rolled_back', 'deploy_id' => 'd-1', 'to_version' => '2.1.0', 'message' => 'health check failed'],
        ]));

        $this->artisan('ft:updates:sync')->assertSuccessful();
        $this->artisan('ft:updates:sync')->assertSuccessful();

        Notification::assertSentOnDemandTimes(UpdateNotice::class, 1);
        Notification::assertSentOnDemand(UpdateNotice::class, fn (UpdateNotice $notice): bool => $notice->kind === 'failed');
    }

    public function test_nothing_is_sent_without_platform_administrators_or_news(): void
    {
        $this->artisan('ft:updates:sync')->assertSuccessful();

        config(['platform.admins' => []]);
        $this->writeAvailable('2.1.0');
        $this->artisan('ft:updates:sync')->assertSuccessful();

        Notification::assertNothingSent();
    }

    private function writeAvailable(string $version): void
    {
        file_put_contents($this->directory.'/available.json', json_encode([
            'schema' => 1,
            'releases' => [['version' => $version, 'installable' => true, 'requires_maintenance' => false]],
        ]));
    }
}
