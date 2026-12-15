<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Concurrency;

use App\Models\User;
use FountainTrade\Core\Console\Commands\BackfillTenantPlans;
use FountainTrade\Core\Console\Commands\PruneUnverifiedRegistrations;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RegistrationRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithTenantRoles;

    private const string HOLDER = 'registration_race_holder';

    private Connection $holder;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The race tests need a real MariaDB server.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('The race tests need proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        $default = (string) config('database.default');
        config(['database.connections.'.self::HOLDER => config('database.connections.'.$default)]);
        $this->holder = $this->app->make(DatabaseManager::class)->connection(self::HOLDER);

        $setting = $this->holder->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');
        $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
        $this->assertSame(1, (int) $setting->enabled, 'The race tests must run with snapshot isolation enabled.');
    }

    protected function tearDown(): void
    {
        if (isset($this->holder) && $this->holder->transactionLevel() > 0) {
            $this->holder->rollBack();
        }

        $this->app->make(DatabaseManager::class)->purge(self::HOLDER);

        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_two_workspaces_accepting_invitations_for_the_same_new_email_at_once_create_one_account(): void
    {
        $tokens = [$this->invitation('Shop A', 'token-a', 'twin@example.test'), $this->invitation('Shop B', 'token-b', 'twin@example.test')];
        $gate = $this->gatePath();
        $workers = array_map(fn (string $token): array => $this->spawn($gate, 'accept', $token), $tokens);

        foreach ($workers as $worker) {
            $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        }

        touch($gate);
        $results = array_map(fn (array $worker): array => $this->finish($worker), $workers);
        @unlink($gate);

        $outcomes = [];

        foreach ($results as $result) {
            $this->assertSame('', $result['error'], 'A worker reported an unexpected error.');
            $this->assertSame(0, $result['exit']);
            $outcomes[] = $this->decode($result['output']);
        }

        $accepted = array_filter($outcomes, static fn (array $outcome): bool => $outcome['outcome'] === 'accepted');
        $this->assertCount(1, $accepted);

        foreach ($outcomes as $outcome) {
            if ($outcome['outcome'] === 'rejected') {
                $this->assertSame(401, $outcome['status']);
            }
        }

        $this->assertSame(1, User::query()->where('email', 'twin@example.test')->count());
        $userId = (int) User::query()->where('email', 'twin@example.test')->value('id');
        $this->assertSame(1, DB::table('core_tenant_user')->where('user_id', $userId)->count());
    }

    public function test_an_invitation_accepted_while_another_connection_is_creating_the_same_account_is_a_client_error(): void
    {
        $token = $this->invitation('Shop A', 'token-a', 'twin@example.test');
        $gate = $this->gatePath();
        touch($gate);

        $this->holder->beginTransaction();
        $this->holder->table('users')->insert([
            'name' => 'Won The Race',
            'email' => 'twin@example.test',
            'password' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $worker = $this->spawn($gate, 'accept', $token);
        $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        $this->assertBlocked($worker);
        $this->holder->commit();

        $result = $this->finish($worker);
        @unlink($gate);

        $this->assertSame('', $result['error']);
        $this->assertSame(0, $result['exit']);
        $this->assertSame(['outcome' => 'rejected', 'status' => 401], $this->decode($result['output']));
        $this->assertSame(1, User::query()->where('email', 'twin@example.test')->count());
        $this->assertSame(0, DB::table('core_tenant_user')->where('user_id', User::query()->where('email', 'twin@example.test')->value('id'))->count());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'twin@example.test')->value('accepted_at'));
    }

    public function test_two_backfill_runs_at_once_give_every_tenant_exactly_one_plan(): void
    {
        $tenantIds = [];

        for ($index = 1; $index <= 6; $index++) {
            $tenantIds[] = Tenant::create(['name' => 'Planless '.$index])->id;
        }

        $gate = $this->gatePath();
        $workers = [
            $this->spawn($gate, 'artisan', BackfillTenantPlans::NAME),
            $this->spawn($gate, 'artisan', BackfillTenantPlans::NAME),
        ];

        foreach ($workers as $worker) {
            $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        }

        touch($gate);
        $results = array_map(fn (array $worker): array => $this->finish($worker), $workers);
        @unlink($gate);

        $assigned = 0;

        foreach ($results as $result) {
            $this->assertSame('', $result['error'], 'A worker reported an unexpected error.');
            $this->assertSame(0, $result['exit']);
            $decoded = $this->decode($result['output']);
            $this->assertSame(0, $decoded['exit']);
            $assigned += preg_match('/to (\d+) tenants/', (string) $decoded['output'], $matches) === 1 ? (int) $matches[1] : 0;
        }

        $this->assertSame(6, $assigned);
        $this->assertSame(6, DB::table('core_tenant_entitlements')->count());
        $this->assertSame(6, DB::table('core_tenant_entitlements')->whereIn('tenant_id', $tenantIds)->distinct()->count('tenant_id'));
    }

    public function test_the_backfill_leaves_a_plan_written_by_a_concurrent_registration_alone(): void
    {
        $contested = Tenant::create(['name' => 'Contested'])->id;
        $other = Tenant::create(['name' => 'Other'])->id;
        $premium = (int) DB::table('core_plans')->where('slug', PlanSlug::Premium->value)->value('id');
        $gate = $this->gatePath();
        touch($gate);

        $this->holder->beginTransaction();
        $this->holder->table('tenants')->where('id', $contested)->lockForUpdate()->first();

        $worker = $this->spawn($gate, 'artisan', BackfillTenantPlans::NAME);
        $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        $this->assertBlocked($worker);

        $this->holder->table('core_tenant_entitlements')->insert([
            'tenant_id' => $contested,
            'plan_id' => $premium,
            'addons' => '[]',
            'changed_by' => 'registration',
            'changed_from' => 'registration',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->holder->commit();

        $result = $this->finish($worker);
        @unlink($gate);

        $this->assertSame('', $result['error']);
        $this->assertSame(0, $result['exit']);
        $this->assertSame(0, $this->decode($result['output'])['exit']);
        $this->assertSame(2, DB::table('core_tenant_entitlements')->count());
        $this->assertSame($premium, (int) DB::table('core_tenant_entitlements')->where('tenant_id', $contested)->value('plan_id'));
        $this->assertSame(1, DB::table('core_tenant_entitlements')->where('tenant_id', $other)->count());
    }

    public function test_an_email_verified_while_the_cleanup_waits_for_the_lock_keeps_the_account(): void
    {
        [$user, $tenant] = $this->expiredRegistration();
        $gate = $this->gatePath();
        touch($gate);

        $this->holder->beginTransaction();
        $this->holder->table('users')->where('id', $user->id)->lockForUpdate()->first();

        $worker = $this->spawn($gate, 'artisan', PruneUnverifiedRegistrations::NAME);
        $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        $this->assertBlocked($worker);

        $this->holder->table('users')->where('id', $user->id)->update(['email_verified_at' => now(), 'registration_expires_at' => null]);
        $this->holder->commit();

        $result = $this->finish($worker);
        @unlink($gate);

        $this->assertSame('', $result['error'], 'The cleanup reported an exception instead of re-reading the row.');
        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('Removed 0 unverified registration(s), skipped 1.', $this->decode($result['output'])['output']);
        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNotNull(Tenant::query()->find($tenant->id));
    }

    public function test_a_colleague_joining_while_the_cleanup_waits_keeps_the_workspace(): void
    {
        [$user, $tenant] = $this->expiredRegistration();
        $colleague = User::factory()->create();
        $gate = $this->gatePath();
        touch($gate);

        $this->holder->beginTransaction();
        $this->holder->table('tenants')->where('id', $tenant->id)->lockForUpdate()->first();

        $worker = $this->spawn($gate, 'artisan', PruneUnverifiedRegistrations::NAME);
        $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        $this->assertBlocked($worker);

        $this->holder->table('core_tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $colleague->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->holder->commit();

        $result = $this->finish($worker);
        @unlink($gate);

        $this->assertSame('', $result['error']);
        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('Removed 0 unverified registration(s), skipped 1.', $this->decode($result['output'])['output']);
        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNotNull(Tenant::query()->find($tenant->id));
        $this->assertNotNull(User::query()->find($colleague->id));
    }

    public function test_the_cleanup_removes_an_expired_registration_that_nobody_touches(): void
    {
        [$user, $tenant] = $this->expiredRegistration();
        $gate = $this->gatePath();
        touch($gate);

        $worker = $this->spawn($gate, 'artisan', PruneUnverifiedRegistrations::NAME);
        $this->assertSame("ready 1\n", fgets($worker['pipes'][1]));
        $result = $this->finish($worker);
        @unlink($gate);

        $this->assertSame('', $result['error']);
        $this->assertStringContainsString('Removed 1 unverified registration(s), skipped 0.', $this->decode($result['output'])['output']);
        $this->assertNull(User::query()->find($user->id));
        $this->assertNull(Tenant::withTrashed()->find($tenant->id));
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function expiredRegistration(): array
    {
        $tenant = Tenant::create(['name' => 'Unverified Shop']);
        $user = $this->memberWithRole($tenant, SystemRole::Owner, ['email_verified_at' => null]);
        $user->forceFill(['registration_expires_at' => now()->subMinute()])->save();
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, PlanSlug::Business);

        return [$user, $tenant];
    }

    private function invitation(string $tenantName, string $token, string $email): string
    {
        $tenant = Tenant::create(['name' => $tenantName]);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, PlanSlug::Premium);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, static fn () => TenantInvitation::create([
            'email' => $email,
            'role' => 'cashier',
            'token_hash' => TenantInvitation::hashToken($token),
            'invited_by' => $owner->id,
            'expires_at' => now()->addDay(),
        ]));

        return $token;
    }

    private function gatePath(): string
    {
        $gate = tempnam(sys_get_temp_dir(), 'race-gate-');
        $this->assertIsString($gate);
        unlink($gate);

        return $gate;
    }

    /**
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function spawn(string $gate, string $action, string $argument): array
    {
        $handle = proc_open(
            [PHP_BINARY, dirname(__DIR__).'/Support/race_worker.php', $gate, $action, $argument],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['APP_ENV' => 'testing']),
        );
        $this->assertIsResource($handle);

        return ['handle' => $handle, 'pipes' => $pipes];
    }

    /**
     * @param  array{handle: resource, pipes: array<int, resource>}  $worker
     * @return array{exit: int, output: string, error: string}
     */
    private function finish(array $worker): array
    {
        $output = (string) stream_get_contents($worker['pipes'][1]);
        $error = (string) stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);

        return ['exit' => proc_close($worker['handle']), 'output' => $output, 'error' => $error];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $output): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output)), static fn (string $line): bool => $line !== '' && $line !== 'started'));
        $decoded = json_decode($lines[count($lines) - 1] ?? '', true);
        $this->assertIsArray($decoded, 'The worker printed no result: '.$output);

        return $decoded;
    }

    /**
     * @param  array{handle: resource, pipes: array<int, resource>}  $worker
     */
    private function assertBlocked(array $worker): void
    {
        $this->assertSame("started\n", fgets($worker['pipes'][1]));

        usleep(1_500_000);

        $this->assertTrue(proc_get_status($worker['handle'])['running'], 'The worker finished instead of waiting for the lock held by the other connection.');
    }
}
