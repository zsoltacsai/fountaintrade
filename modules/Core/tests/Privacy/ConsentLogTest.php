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
