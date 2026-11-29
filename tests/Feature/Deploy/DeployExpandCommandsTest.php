<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DeployExpandCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_core_module_registers_the_permission_sync_as_an_expand_step(): void
    {
        $this->assertContains('ft:permissions:sync', config('deploy.expand_commands'));
    }

    public function test_the_expand_phase_runs_the_registered_steps_after_migrating(): void
    {
        DB::table('core_permissions')->where('name', 'core.members.view')->delete();

        $this->artisan('ft:migrate')
            ->expectsOutputToContain('Expand step: ft:permissions:sync')
            ->assertSuccessful();

        $this->assertTrue(DB::table('core_permissions')->where('name', 'core.members.view')->exists());
    }

    public function test_a_failing_expand_step_fails_the_expand_phase(): void
    {
        Artisan::command('ft:test-expand-fail', fn (): int => 1);
        config(['deploy.expand_commands' => ['ft:test-expand-fail']]);

        $this->artisan('ft:migrate')
            ->expectsOutputToContain('Expand step failed: ft:test-expand-fail')
            ->assertExitCode(1);
    }

    public function test_the_check_mode_runs_no_expand_step(): void
    {
        DB::table('core_permissions')->where('name', 'core.members.view')->delete();

        $this->artisan('ft:migrate', ['--check' => true])
            ->doesntExpectOutputToContain('Expand step')
            ->assertSuccessful();

        $this->assertFalse(DB::table('core_permissions')->where('name', 'core.members.view')->exists());
    }
}
