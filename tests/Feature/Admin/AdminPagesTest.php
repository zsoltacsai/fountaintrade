<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com']]);

        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_the_plans_page_lists_the_catalogue(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/plans')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/plans/Index')
                ->has('plans', 6)
                ->has('addons', 7),
            );
    }

    public function test_the_system_page_shows_the_runtime_and_the_checks(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/system')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/System')
                ->has('checks')
                ->where('runtime.environment', app()->environment())
                ->has('counts.tenants')
                ->has('metrics.queues')
                ->has('metrics.exceptions.window_minutes')
                ->where('host.available', false),
            );
    }

    public function test_the_system_page_shows_the_host_monitor_status(): void
    {
        $directory = sys_get_temp_dir().'/ft-system-'.bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);
        file_put_contents($directory.'/monitor.json', json_encode([
            'schema' => 1,
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'interval_seconds' => 60,
            'overall' => 'ok',
            'checks' => ['backup' => ['status' => 'ok', 'message' => 'last successful full backup 1 hours ago']],
        ]));
        config(['monitoring.status_dir' => $directory]);

        $this->actingAs($this->admin)
            ->get('/admin/system')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('host.available', true)
                ->where('host.overall', 'ok')
                ->where('host.checks.backup.status', 'ok'),
            );

        unlink($directory.'/monitor.json');
        rmdir($directory);
    }

    public function test_the_modules_page_lists_the_installed_modules(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/modules')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/Modules')
                ->where('modules', fn ($modules): bool => collect($modules)->contains(fn (array $module): bool => $module['name'] === 'core' && $module['version'] !== '')),
            );
    }

    public function test_the_modules_page_is_closed_to_other_users(): void
    {
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get('/admin/modules')
            ->assertForbidden();
    }
}
