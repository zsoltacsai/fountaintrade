<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Coupons\CouponIssuer;
use FountainTrade\Billing\Coupons\FriendRegistrationSwitch;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait InteractsWithBilling
{
    protected function enableBilling(): void
    {
        $this->enableFeature('billing.subscriptions');
    }

    protected function enableCoupons(): void
    {
        $this->enableBilling();
        $this->enableFeature('billing.coupons');
        $this->app->make(FriendRegistrationSwitch::class)->set(true, 1, 'Test');
    }

    /**
     * @param  list<string>|null  $countries
     */
    protected function issueCode(string $plan = 'friend', ?int $months = null, ?CarbonImmutable $expiresAt = null, ?array $countries = null): string
    {
        $issued = $this->app->make(CouponIssuer::class)->issue('Test batch', $plan, $months, $expiresAt, null, $countries, 1, 1, 'Test');

        return $issued['codes'][0];
    }

    protected function createProfile(int $tenantId, ?string $taxNumber, string $contactEmail): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
            'tax_number' => $taxNumber,
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => $contactEmail,
            'invoice_notification_email' => $contactEmail,
            'timezone' => 'Europe/Budapest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function createSubscription(int $tenantId, SubscriptionStatus $status, BillingMode $mode, string $plan = 'starter', ?CarbonImmutable $compedUntil = null): Subscription
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn (): Subscription => Subscription::query()->create([
            'public_id' => strtolower((string) Str::ulid()),
            'status' => $status,
            'billing_mode' => $mode,
            'plan_slug' => $plan,
            'comped_until' => $compedUntil,
        ]));
    }

    protected function seedPrices(): void
    {
        Artisan::call('ft:billing:prices:seed');
    }

    protected function createTenant(string $name = 'Billing Store', string $currency = 'HUF'): int
    {
        return (int) DB::table('tenants')->insertGetId([
            'name' => $name,
            'slug' => 'billing-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => $currency,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, string $name = 'Billing Store', string $currency = 'HUF'): array
    {
        $tenantId = $this->createTenant($name, $currency);
        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('core_roles')
            ->whereNull('tenant_id')
            ->where('guard_name', TenantPermissions::GUARD)
            ->where('name', $role->value)
            ->value('id');

        DB::table('core_model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return [$tenantId, $user];
    }

    protected function actAsTenant(int $tenantId): void
    {
        $this->seedCountries();

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => 'billing-selection-'.$tenantId.'-'.bin2hex(random_bytes(8))]]);
    }

    protected function platformAdmin(): User
    {
        config(['platform.admins' => ['billing-admin@example.com']]);

        return User::factory()->create([
            'email' => 'billing-admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    protected function seedCountries(): void
    {
        DB::table('core_countries')->insertOrIgnore([
            'code' => 'HU',
            'name_hu' => 'Magyarország',
            'name_en' => 'Hungary',
            'default_currency' => 'HUF',
            'default_locale' => 'hu',
            'default_timezone' => 'Europe/Budapest',
            'capability_level' => 'full',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function administration(): SubscriptionAdministration
    {
        return $this->app->make(SubscriptionAdministration::class);
    }
}
