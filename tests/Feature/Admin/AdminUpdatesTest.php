<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Updates\UpdateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AdminUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/ft-updates-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/status/requests', 0777, true);
        mkdir($this->directory.'/inbox', 0777, true);

        $pair = sodium_crypto_sign_keypair();

        config([
            'platform.admins' => ['admin@example.com'],
            'updates.status_dir' => $this->directory.'/status',
            'updates.inbox_dir' => $this->directory.'/inbox',
            'updates.signing_key' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'updates.version' => '2.0.1',
        ]);

        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);

        Cache::forget(UpdateManager::PENDING_KEY);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/{status/requests,status,inbox}/*', GLOB_BRACE) ?: [] as $file) {
            is_file($file) && unlink($file);
        }

        foreach (['/status/requests', '/status', '/inbox', ''] as $suffix) {
            @rmdir($this->directory.$suffix);
        }

        parent::tearDown();
    }

    public function test_the_page_is_closed_to_non_administrators(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get('/admin/updates')->assertForbidden();
        $this->actingAs($user)->post('/admin/updates/check')->assertForbidden();
    }

    public function test_the_page_works_without_any_status_files(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/updates')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/Updates')
                ->where('agent.online', false)
                ->where('current', null)
                ->where('available', [])
                ->where('busy', false)
                ->where('configured', true),
            );
    }

    public function test_the_page_shows_the_status_exported_by_the_agent(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->get('/admin/updates')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('agent.online', true)
                ->where('current.active.version', '2.0.1')
                ->where('current.inactive.version', '2.0.0')
                ->has('available', 1)
                ->where('available.0.version', '2.1.0')
                ->where('available.0.installable', true),
            );
    }

    public function test_a_stale_heartbeat_marks_the_agent_offline(): void
    {
        $this->publishStatus(installed: true, heartbeat: now()->subMinutes(10)->toIso8601String());

        $this->actingAs($this->admin)
            ->get('/admin/updates')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('agent.online', false));
    }

    public function test_an_install_request_is_signed_audited_and_written_to_the_inbox(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '2.1.0', 'password' => 'password'])
            ->assertRedirect('/admin/updates');

        $requests = glob($this->directory.'/inbox/*.json') ?: [];
        $this->assertCount(1, $requests);

        $payload = json_decode((string) file_get_contents($requests[0]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('deploy', $payload['action']);
        $this->assertSame('2.1.0', $payload['version']);
        $this->assertSame('admin@example.com', $payload['requested_by']);
        $this->assertSame(1, $payload['v']);
        $this->assertSame(basename($requests[0], '.json'), $payload['id']);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'platform.update.deploy_requested')->count());
    }

    public function test_the_written_signature_verifies_with_openssl_the_way_the_agent_checks_it(): void
    {
        $pair = sodium_crypto_sign_keypair();
        config(['updates.signing_key' => base64_encode(sodium_crypto_sign_secretkey($pair))]);
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/rollback', ['password' => 'password'])
            ->assertRedirect('/admin/updates');

        $request = (glob($this->directory.'/inbox/*.json') ?: [])[0];
        $signature = base64_decode((string) file_get_contents(substr($request, 0, -5).'.sig'), true);
        $this->assertIsString($signature);
        $this->assertSame(64, strlen($signature));
        $this->assertTrue(sodium_crypto_sign_verify_detached($signature, (string) file_get_contents($request), sodium_crypto_sign_publickey($pair)));

        if (! $this->opensslSupportsRawEd25519()) {
            $this->markTestIncomplete('openssl without pkeyutl -rawin; libsodium verification passed.');
        }

        $public = $this->directory.'/public.pem';
        file_put_contents($public, "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode((string) hex2bin('302a300506032b6570032100').sodium_crypto_sign_publickey($pair)), 64, "\n")."-----END PUBLIC KEY-----\n");
        file_put_contents($this->directory.'/sig.bin', $signature);

        exec(sprintf('openssl pkeyutl -verify -pubin -inkey %s -rawin -in %s -sigfile %s 2>&1', escapeshellarg($public), escapeshellarg($request), escapeshellarg($this->directory.'/sig.bin')), $output, $code);
        @unlink($public);
        @unlink($this->directory.'/sig.bin');

        $this->assertSame(0, $code, implode("\n", $output));
    }

    public function test_the_actions_need_the_current_password(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '2.1.0', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->admin)
            ->post('/admin/updates/rollback', ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
    }

    public function test_only_installable_listed_versions_are_accepted(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '9.9.9', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->publishStatus(installed: true, installable: false);

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '2.1.0', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
    }

    public function test_a_request_is_refused_while_the_agent_is_offline_or_busy(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/updates/check')
            ->assertSessionHasErrors('update');

        $this->publishStatus(installed: true, running: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/check')
            ->assertSessionHasErrors('update');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
    }

    public function test_a_second_request_waits_until_the_first_has_a_result(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect('/admin/updates');
        $this->actingAs($this->admin)->post('/admin/updates/check')->assertSessionHasErrors('update');
        $this->assertCount(1, glob($this->directory.'/inbox/*.json') ?: []);

        $id = basename((glob($this->directory.'/inbox/*.json') ?: [])[0], '.json');
        file_put_contents($this->directory.'/status/requests/'.$id.'.json', json_encode(['schema' => 1, 'id' => $id, 'status' => 'executed', 'reason' => null]));

        $this->actingAs($this->admin)
            ->get('/admin/updates')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('pending.id', $id)
                ->where('pending.result.status', 'executed')
                ->where('busy', false),
            );

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect('/admin/updates');
    }

    public function test_requests_are_refused_without_a_signing_key(): void
    {
        config(['updates.signing_key' => null]);
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/check')
            ->assertSessionHasErrors('update');
    }

    public function test_rejected_and_refused_requests_are_audited_without_values(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '2.1.0', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->admin)
            ->post('/admin/updates/install', ['version' => '9.9.9', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $rejected = DB::table('core_audit_logs')->where('action', 'platform.update.deploy_rejected')->first();
        $refused = DB::table('core_audit_logs')->where('action', 'platform.update.deploy_refused')->first();

        $this->assertNotNull($rejected);
        $this->assertNotNull($refused);
        $this->assertSame(['reason' => 'password'], json_decode((string) $rejected->context, true));
        $this->assertSame(['reason' => 'unknown_version'], json_decode((string) $refused->context, true));
        $this->assertStringNotContainsString('wrong-password', json_encode(DB::table('core_audit_logs')->get()->all(), JSON_THROW_ON_ERROR));
    }

    public function test_the_submit_lock_is_released_after_a_request(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect('/admin/updates');

        $lock = Cache::lock('updates.submit', 5);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_a_request_the_agent_never_answered_stops_blocking_once_it_has_lapsed(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect('/admin/updates');
        $this->actingAs($this->admin)->post('/admin/updates/check')->assertSessionHasErrors('update');

        $this->travel((int) config('updates.request_ttl') + 61)->seconds();
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect('/admin/updates');
    }

    public function test_a_host_file_sync_request_is_signed_audited_and_written_to_the_inbox(): void
    {
        $this->publishStatus(installed: true, hostFiles: ['changed' => ['compose.prod.yaml'], 'requires_update' => true]);

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'password'])
            ->assertRedirect('/admin/updates');

        $requests = glob($this->directory.'/inbox/*.json') ?: [];
        $this->assertCount(1, $requests);

        $payload = json_decode((string) file_get_contents($requests[0]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('sync', $payload['action']);
        $this->assertSame('2.1.0', $payload['version']);
        $this->assertSame(['action', 'expires_at', 'id', 'issued_at', 'requested_by', 'v', 'version'], collect($payload)->keys()->sort()->values()->all());
        $this->assertFileExists(substr($requests[0], 0, -5).'.sig');
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'platform.update.sync_requested')->count());
    }

    public function test_a_host_file_sync_needs_the_current_password_and_a_listed_version(): void
    {
        $this->publishStatus(installed: true, hostFiles: ['changed' => ['ops'], 'requires_update' => false]);

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '9.9.9', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'platform.update.sync_rejected')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'platform.update.sync_refused')->count());
    }

    public function test_a_release_that_does_not_change_the_host_files_is_not_synced(): void
    {
        $this->publishStatus(installed: true, hostFiles: ['changed' => [], 'requires_update' => false]);

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
    }

    public function test_a_release_without_host_file_information_can_still_be_synced(): void
    {
        $this->publishStatus(installed: true);

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'password'])
            ->assertRedirect('/admin/updates');

        $this->assertCount(1, glob($this->directory.'/inbox/*.json') ?: []);
    }

    public function test_a_host_file_sync_is_refused_while_the_agent_is_offline_or_busy(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->publishStatus(installed: true, running: true, hostFiles: ['changed' => ['ops'], 'requires_update' => true]);

        $this->actingAs($this->admin)
            ->post('/admin/updates/sync', ['version' => '2.1.0', 'password' => 'password'])
            ->assertSessionHasErrors('update');

        $this->assertSame([], glob($this->directory.'/inbox/*') ?: []);
    }

    public function test_the_sync_page_data_carries_the_host_file_information(): void
    {
        $this->publishStatus(installed: true, hostFiles: ['changed' => ['compose.prod.yaml'], 'requires_update' => true]);

        $this->actingAs($this->admin)
            ->get('/admin/updates')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('available.0.host_files.changed', ['compose.prod.yaml'])
                ->where('available.0.host_files.requires_update', true),
            );
    }

    private function opensslSupportsRawEd25519(): bool
    {
        exec('openssl pkeyutl -help 2>&1', $output);

        return str_contains(implode("\n", $output), '-rawin');
    }

    private function publishStatus(bool $installed, ?string $heartbeat = null, bool $running = false, bool $installable = true, ?array $hostFiles = null): void
    {
        $status = $this->directory.'/status';

        file_put_contents($status.'/agent.json', json_encode(['schema' => 1, 'heartbeat_at' => $heartbeat ?? now()->toIso8601String()]));
        file_put_contents($status.'/current.json', json_encode([
            'schema' => 1,
            'installed' => $installed,
            'running' => $running,
            'maintenance' => false,
            'active' => ['color' => 'blue', 'version' => '2.0.1'],
            'inactive' => ['color' => 'green', 'version' => '2.0.0'],
            'last_result' => null,
        ]));
        file_put_contents($status.'/available.json', json_encode([
            'schema' => 1,
            'checked_at' => now()->toIso8601String(),
            'error' => null,
            'releases' => [[
                'version' => '2.1.0',
                'tag' => 'v2.1.0',
                'published_at' => now()->toIso8601String(),
                'prerelease' => false,
                'notes_url' => 'https://example.test/notes',
                'min_upgrade_from' => '2.0.0',
                'requires_maintenance' => false,
                'maintenance_reason' => '',
                'installable' => $installable,
                'reason' => $installable ? null : 'prerelease',
                'modules_changed' => ['Core'],
                'migrations' => ['expand' => 1, 'contract' => 0],
            ] + ($hostFiles === null ? [] : ['host_files' => $hostFiles])],
        ]));
    }
}
