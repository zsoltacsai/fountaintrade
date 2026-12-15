<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Registration;

use App\Models\User;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RegistrationPlanTest extends TestCase
{
    use RefreshDatabase;

    private const string CODE = 'abcdefghij12';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CountryVatSeeder::class);
        Notification::fake();
    }

    public function test_the_chosen_plan_is_assigned_to_the_new_workspace_during_registration(): void
    {
        Event::fake([TenantCreated::class, PlanChanged::class]);

        $this->post(route('register.store'), $this->payload(['plan' => 'premium']))
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $tenant = Tenant::query()->firstOrFail();
        $entitlement = TenantEntitlement::withoutTenantScope()->where('tenant_id', $tenant->id)->with('plan')->firstOrFail();

        $this->assertSame('premium', $entitlement->plan->slug);
        $this->assertSame('registration', $entitlement->changed_from);
        $this->assertSame('user:'.$user->id, $entitlement->changed_by);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function (): void {
            $entitlements = $this->app->make(Entitlements::class);
            $this->assertTrue($entitlements->hasPlan());
            $this->assertSame('premium', $entitlements->currentPlan()?->slug);
            $this->assertSame(10, $entitlements->limit('users'));
        });

        Event::assertDispatched(PlanChanged::class, static fn (PlanChanged $event): bool => $event->tenantId === $tenant->id
            && $event->previousPlan === null
            && $event->newPlan === 'premium'
            && $event->source === 'registration');
        Event::assertDispatched(TenantCreated::class, static fn (TenantCreated $event): bool => $event->tenantId === $tenant->id
            && $event->planSlug === 'premium'
            && $event->referralCode === null);
    }

    public function test_the_plan_slug_is_normalized(): void
    {
        $this->post(route('register.store'), $this->payload(['plan' => ' Starter ']))
            ->assertRedirect(route('dashboard', absolute: false));

        $tenant = Tenant::query()->firstOrFail();

        $this->assertSame('starter', TenantEntitlement::withoutTenantScope()->where('tenant_id', $tenant->id)->with('plan')->firstOrFail()->plan->slug);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedPlans(): iterable
    {
        yield 'missing' => [''];
        yield 'internal friend plan' => ['friend'];
        yield 'enterprise on request' => ['enterprise'];
        yield 'retired plan' => ['start'];
        yield 'unknown' => ['platinum'];
    }

    #[DataProvider('rejectedPlans')]
    public function test_a_plan_that_cannot_be_selected_is_rejected_without_creating_records(string $plan): void
    {
        $this->from(route('register'))
            ->post(route('register.store'), $this->payload(['plan' => $plan]))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('plan');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Tenant::query()->count());
        $this->assertSame(0, TenantEntitlement::withoutTenantScope()->count());
    }

    public function test_the_configured_list_narrows_the_selectable_plans(): void
    {
        config(['core_tenancy.registration.plans' => ['business']]);

        $this->get(route('register'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('plans', 1)
                ->where('plans.0.slug', 'business'));

        $this->from(route('register'))
            ->post(route('register.store'), $this->payload(['plan' => 'starter']))
            ->assertSessionHasErrors('plan');

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_the_registration_page_lists_the_public_plans_with_limits_and_without_prices(): void
    {
        $this->get(route('register'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('plans', 3)
                ->where('plans.0.slug', 'starter')
                ->where('plans.0.limits.users', 1)
                ->where('plans.1.slug', 'business')
                ->where('plans.2.slug', 'premium')
                ->where('plans.2.limits.products', null)
                ->missing('plans.0.prices'));
    }

    public function test_a_database_uniqueness_conflict_during_registration_is_a_validation_error(): void
    {
        $inserted = false;

        User::creating(static function () use (&$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;
            DB::table('users')->insert([
                'name' => 'Concurrent',
                'email' => 'owner@example.test',
                'password' => 'x',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->from(route('register'))
            ->post(route('register.store'), $this->payload())
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_the_referral_code_in_the_url_is_announced_only_while_the_referral_program_is_on(): void
    {
        $this->get(route('register', ['ref' => self::CODE]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('referral.active', false)
                ->where('referral.code', null));

        $this->enableFeature('billing.referrals');

        $this->get(route('register', ['ref' => self::CODE]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('referral.active', true)
                ->where('referral.code', self::CODE));

        $this->get(route('register', ['ref' => strtoupper(self::CODE)]))
            ->assertInertia(fn (Assert $page): Assert => $page->where('referral.code', self::CODE));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedReferralCodes(): iterable
    {
        yield 'too short' => ['abc'];
        yield 'too long' => ['abcdefghij123'];
        yield 'symbols' => ['abcdefghij1-'];
    }

    #[DataProvider('malformedReferralCodes')]
    public function test_a_malformed_referral_code_is_ignored_without_an_error(string $code): void
    {
        $this->enableFeature('billing.referrals');

        $this->get(route('register', ['ref' => $code]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('referral.active', false)
                ->where('referral.code', null));

        Event::fake([TenantCreated::class]);

        $this->post(route('register.store'), $this->payload(['referral_code' => $code]))
            ->assertRedirect(route('dashboard', absolute: false));

        Event::assertDispatched(TenantCreated::class, static fn (TenantCreated $event): bool => $event->referralCode === null);
    }

    public function test_the_referral_code_only_travels_in_the_tenant_created_event(): void
    {
        $this->enableFeature('billing.referrals');
        Event::fake([TenantCreated::class]);

        $this->post(route('register.store'), $this->payload(['referral_code' => strtoupper(self::CODE)]))
            ->assertRedirect(route('dashboard', absolute: false));

        Event::assertDispatched(TenantCreated::class, static fn (TenantCreated $event): bool => $event->referralCode === self::CODE);
        $this->assertSame(0, DB::table('core_audit_logs')->where('context', 'like', '%'.self::CODE.'%')->count());
    }

    public function test_the_referral_code_is_dropped_when_the_referral_program_is_off_and_registration_still_succeeds(): void
    {
        Event::fake([TenantCreated::class]);

        $this->post(route('register.store'), $this->payload(['referral_code' => self::CODE]))
            ->assertRedirect(route('dashboard', absolute: false));

        Event::assertDispatched(TenantCreated::class, static fn (TenantCreated $event): bool => $event->referralCode === null);
        $this->assertSame(1, Tenant::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'plan' => 'business',
            'country_code' => 'HU',
            'company_type' => 'company',
            'legal_name' => 'Minta Kereskedelmi Kft.',
            'tax_number' => '12345678-2-42',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Nador',
            'headquarters_street_type' => 'utca',
            'headquarters_house_number' => '12',
            'name' => 'Owner User',
            'email' => 'owner@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ], $overrides);
    }
}
