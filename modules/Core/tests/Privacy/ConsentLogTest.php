<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use App\Models\User;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ConsentLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_the_choice_with_the_policy_version_and_the_visitor(): void
    {
        $this->app->make(ConsentLog::class)->record(new ConsentChoice(
            categories: ['analytics' => true, 'marketing' => false],
            policyVersion: '2026-11',
            source: 'banner',
            visitorId: 'visitor-1',
        ));

        $row = $this->row();

        $this->assertSame('2026-11', $row['policy_version']);
        $this->assertSame('banner', $row['source']);
        $this->assertSame('visitor-1', $row['visitor_id']);
        $this->assertNull($row['tenant_id']);
        $this->assertNull($row['user_id']);
        $this->assertSame(
            ['necessary' => true, 'analytics' => true, 'marketing' => false],
            $this->categories($row),
        );
    }

    public function test_the_necessary_category_cannot_be_turned_off_and_unknown_keys_are_dropped(): void
    {
        $this->app->make(ConsentLog::class)->record(new ConsentChoice(
            categories: ['necessary' => false, 'tracking' => true],
            policyVersion: '2026-11',
        ));

        $this->assertSame(
            ['necessary' => true, 'analytics' => false, 'marketing' => false],
            $this->categories($this->row()),
        );
    }

    public function test_it_records_the_actor_and_the_tenant_when_they_are_known(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::create(['name' => 'Corner Shop']);
        $this->actingAs($user);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->app->make(ConsentLog::class)->record(new ConsentChoice(
            categories: ['analytics' => true],
            policyVersion: '2026-11',
            source: 'settings',
        ));

        $row = $this->row();

        $this->assertSame($tenant->id, (int) $row['tenant_id']);
        $this->assertSame($user->id, (int) $row['user_id']);
        $this->assertSame('settings', $row['source']);
    }

    public function test_the_history_returns_the_visitor_and_user_choices_newest_first(): void
    {
        $user = User::factory()->create();
        $log = $this->app->make(ConsentLog::class);

        $log->record(new ConsentChoice(['analytics' => false], '2026-11', 'banner', 'visitor-1'));
        $log->record(new ConsentChoice(['analytics' => true, 'marketing' => false], '2026-11', 'settings', 'visitor-1', true));
        $log->record(new ConsentChoice(['analytics' => true], '2026-11', 'banner', 'visitor-2'));

        $history = $log->history('visitor-1', null);

        $this->assertCount(2, $history);
        $this->assertSame('settings', $history[0]->source);
        $this->assertTrue($history[0]->globalPrivacyControl);
        $this->assertSame(['necessary' => true, 'analytics' => true, 'marketing' => false], $history[0]->categories);
        $this->assertSame('banner', $history[1]->source);
        $this->assertFalse($history[1]->globalPrivacyControl);

        $this->actingAs($user);
        $log->record(new ConsentChoice(['marketing' => true], '2026-11', 'settings', 'visitor-3'));

        $this->assertCount(1, $log->history(null, $user->id));
        $this->assertCount(1, $log->history('visitor-1', $user->id));
        $this->assertCount(2, $log->history('visitor-1', null));
    }

    public function test_two_accounts_in_the_same_browser_do_not_see_each_others_history(): void
    {
        $log = $this->app->make(ConsentLog::class);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first);
        $log->record(new ConsentChoice(['analytics' => true], '2026-11', 'settings', 'shared-browser'));
        $this->actingAs($second);
        $log->record(new ConsentChoice(['marketing' => true], '2026-11', 'settings', 'shared-browser'));

        $this->assertCount(1, $log->history('shared-browser', $first->id));
        $this->assertCount(1, $log->history('shared-browser', $second->id));
        $this->assertTrue($log->history('shared-browser', $first->id)[0]->categories['analytics']);
        $this->assertFalse($log->history('shared-browser', $second->id)[0]->categories['analytics']);
        $this->assertSame([], $log->history('shared-browser', null));
    }

    public function test_the_history_of_a_signed_in_user_is_limited_to_the_current_workspace(): void
    {
        $user = User::factory()->create();
        $first = Tenant::create(['name' => 'First Shop']);
        $second = Tenant::create(['name' => 'Second Shop']);
        $log = $this->app->make(ConsentLog::class);
        $context = $this->app->make(ManagesTenantContext::class);
        $this->actingAs($user);

        $context->runAs($first->id, fn () => $log->record(new ConsentChoice(['analytics' => true], '2026-11', 'settings', 'visitor-1')));
        $context->runAs($second->id, fn () => $log->record(new ConsentChoice(['marketing' => true], '2026-11', 'settings', 'visitor-1')));

        $inFirst = $context->runAs($first->id, fn () => $log->history('visitor-1', $user->id));
        $inSecond = $context->runAs($second->id, fn () => $log->history('visitor-1', $user->id));

        $this->assertCount(1, $inFirst);
        $this->assertTrue($inFirst[0]->categories['analytics']);
        $this->assertCount(1, $inSecond);
        $this->assertTrue($inSecond[0]->categories['marketing']);
        $this->assertCount(2, $log->history('visitor-1', $user->id));
    }

    public function test_the_history_is_empty_without_an_identity_and_respects_the_limit(): void
    {
        $log = $this->app->make(ConsentLog::class);

        foreach (range(1, 3) as $ignored) {
            $log->record(new ConsentChoice(['analytics' => true], '2026-11', 'banner', 'visitor-1'));
        }

        $this->assertSame([], $log->history(null, null));
        $this->assertCount(2, $log->history('visitor-1', null, 2));
        $this->assertSame([], $log->history('someone-else', null));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        $row = DB::table('core_consent_logs')->first();

        $this->assertNotNull($row);

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, bool>
     */
    private function categories(array $row): array
    {
        $decoded = json_decode((string) $row['categories'], true);

        $this->assertIsArray($decoded);

        /** @var array<string, bool> $categories */
        $categories = $decoded;

        return $categories;
    }
}
