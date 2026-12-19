<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class FirstLocationStepTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.onboarding');
    }

    public function test_the_step_is_offered_only_while_the_workspace_has_no_location(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->assertNotNull($this->step($owner, 'location'));

        $this->createLocation($tenantId);

        $this->assertNull($this->step($owner, 'location'));
    }

    public function test_applying_the_step_creates_the_first_location_and_keeps_the_step_listed_as_completed(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        Event::fake([LocationCreated::class]);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), [
                'code' => 'MAIN',
                'name' => 'Corner shop',
                'city' => 'Budapest',
                'unknown' => 'dropped',
            ])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');

        $this->assertDatabaseHas('inventory_locations', [
            'tenant_id' => $tenantId,
            'code' => 'MAIN',
            'name' => 'Corner shop',
            'city' => 'Budapest',
            'active' => true,
        ]);
        Event::assertDispatched(LocationCreated::class, static fn (LocationCreated $event): bool => $event->tenantId === $tenantId && $event->code === 'MAIN');

        $step = $this->step($owner, 'location');

        $this->assertNotNull($step);
        $this->assertSame('completed', $step['status']);
    }

    public function test_a_completed_step_applied_again_creates_no_further_location(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'MAIN', 'name' => 'Shop'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'SECOND', 'name' => 'Another shop'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertSame(1, DB::table('inventory_locations')->where('tenant_id', $tenantId)->count());
        $this->assertDatabaseMissing('inventory_locations', ['code' => 'SECOND']);

        $step = $this->step($owner, 'location');

        $this->assertNotNull($step);
        $this->assertSame('completed', $step['status']);
    }

    public function test_an_existing_location_blocks_the_step_even_if_it_was_never_applied(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->createLocation($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'SECOND', 'name' => 'Another shop'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertSame(1, DB::table('inventory_locations')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_missing_name_is_rejected_and_creates_no_location(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'MAIN'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame(0, DB::table('inventory_locations')->count());
    }

    public function test_a_member_without_the_location_permission_cannot_apply_the_step(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'MAIN', 'name' => 'Shop'])
            ->assertForbidden();

        $this->assertSame(0, DB::table('inventory_locations')->count());
    }

    public function test_the_same_code_can_be_used_by_another_workspace_but_not_twice_in_one(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'MAIN', 'name' => 'Shop'])
            ->assertOk();

        [$otherId, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherId);

        $this->assertNotNull($this->step($otherOwner, 'location'));
        $this->actingAs($otherOwner)
            ->postJson(route('core.onboarding.apply', ['step' => 'location']), ['code' => 'MAIN', 'name' => 'Other shop'])
            ->assertOk();

        $this->assertSame(1, DB::table('inventory_locations')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('inventory_locations')->where('tenant_id', $otherId)->count());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function step(User $user, string $key): ?array
    {
        $steps = $this->actingAs($user)->getJson(route('core.onboarding.index'))->assertOk()->json('steps');

        foreach ((array) $steps as $step) {
            if (is_array($step) && ($step['key'] ?? null) === $key) {
                return $step;
            }
        }

        return null;
    }
}
