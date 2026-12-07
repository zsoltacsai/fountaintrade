<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PrivateApiCommandsTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enablePrivateApi();
    }

    public function test_the_list_command_shows_the_grants_without_secrets(): void
    {
        $access = $this->serviceAccess();

        $this->assertSame(0, Artisan::call('ft:private-api:list'));

        $output = Artisan::output();
        $this->assertStringContainsString($access['user']->email, $output);
        $this->assertStringNotContainsString(explode('.', $access['raw'])[1], $output);
    }

    public function test_a_single_grant_is_revoked_with_its_tokens_and_audited_without_an_actor(): void
    {
        $access = $this->serviceAccess();
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        $this->assertSame(0, Artisan::call('ft:private-api:revoke', ['grant' => (string) $access['grant']->id, '--reason' => 'Suspected leak']));

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        $row = DB::table('core_audit_logs')->where('action', 'invoicing.private_api.grant.revoked')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->tenant_id);
        $this->assertNull($row->actor_id);
        $this->assertSame('Suspected leak', json_decode($row->context, true)['reason']);
    }

    public function test_the_all_option_is_the_emergency_stop_for_every_grant(): void
    {
        $first = $this->serviceAccess();
        $second = $this->serviceAccess();

        $this->assertSame(0, Artisan::call('ft:private-api:revoke', ['--all' => true]));
        $this->assertStringContainsString('Revoked 2 grants.', Artisan::output());

        foreach ([$first, $second] as $access) {
            $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        }

        $this->assertSame(0, DB::table('invoicing_api_tokens')->whereNull('revoked_at')->count());
    }

    public function test_the_revoke_command_needs_a_target_and_reports_unknown_grants(): void
    {
        $this->assertSame(2, Artisan::call('ft:private-api:revoke'));
        $this->assertSame(1, Artisan::call('ft:private-api:revoke', ['grant' => '999999']));
    }
}
