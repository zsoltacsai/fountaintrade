<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Registration;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Events\TenantSwitched;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CountryVatSeeder::class);
    }

    public function test_the_container_resolves_the_tenant_registration_contract(): void
    {
        $this->assertInstanceOf(TenantRegistration::class, $this->app->make(TenantRegistration::class));
    }

    public function test_hungarian_registration_creates_user_tenant_profile_owner_role_consents_and_selects_tenant(): void
    {
        Notification::fake();
        Event::fake([TenantCreated::class, TenantSwitched::class]);

        $response = $this->post(route('register.store'), $this->hungarianPayload([
            'short_name' => 'Minta Bolt',
            'group_tax_number' => '87654321-5-41',
            'eu_vat_number' => 'hu12345678',
            'registration_number' => '01-09-123456',
            'statistical_code' => '12345678-4791-113-01',
            'mailing_address' => '1051 Budapest, Pf. 10.',
            'bank_name' => 'OTP Bank',
            'bank_account' => '11700001-20000000-00000000',
            'iban' => 'hu42 1177 3016 1111 2222 3333 4444',
            'swift' => 'otpvhuHb',
            'contact_name' => 'Kapcsolat Bela',
            'contact_email' => 'Contact@Example.Test',
            'contact_phone' => '+36301234567',
            'invoice_notification_email' => 'Billing@Example.Test',
            'default_payment_method' => 'cash',
            'default_payment_terms_days' => '14',
            'newsletter_consent' => true,
        ]));

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'owner@example.test')->first();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('+36201112222', $user->phone);
        $this->assertSame('Europe/Budapest', $user->timezone);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame((string) config('core_tenancy.legal.terms_version'), $user->terms_version);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame((string) config('core_tenancy.legal.privacy_version'), $user->privacy_version);
        $this->assertNotNull($user->newsletter_consent_at);
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo($user, VerifyEmail::class);

        $tenant = Tenant::query()->where('name', 'Minta Bolt')->first();
        $this->assertInstanceOf(Tenant::class, $tenant);
        $this->assertSame('HU', $tenant->country_code);
        $this->assertSame('HUF', $tenant->currency_code);
        $this->assertSame('hu', $tenant->settings['locale'] ?? null);

        $dpa = $this->app->make(DpaAcceptances::class)->current($tenant->id);
        $this->assertNotNull($dpa);
        $this->assertSame($user->id, $dpa->userId);
        $this->assertSame('registration', $dpa->source);
        $this->assertSame('eu', $dpa->annex);

        $membership = TenantUser::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();
        $this->assertInstanceOf(TenantUser::class, $membership);
        $this->assertSame(TenantMembershipStatus::Active, $membership->status);
        $this->assertNotNull($membership->last_selected_at);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function () use ($user, $tenant): void {
            $permissions = $this->app->make(TenantPermissions::class);
            $this->assertTrue($permissions->hasRole($user, SystemRole::Owner));

            $profile = TenantProfile::query()->where('tenant_id', $tenant->id)->first();
            $this->assertInstanceOf(TenantProfile::class, $profile);
            $this->assertSame(CompanyType::Company, $profile->company_type);
            $this->assertSame('Minta Kereskedelmi Kft.', $profile->legal_name);
            $this->assertSame('Minta Bolt', $profile->short_name);
            $this->assertSame('12345678-2-42', $profile->tax_number);
            $this->assertSame('87654321-5-41', $profile->group_tax_number);
            $this->assertSame('HU12345678', $profile->eu_vat_number);
            $this->assertSame('01-09-123456', $profile->registration_number);
            $this->assertSame('12345678-4791-113-01', $profile->statistical_code);
            $this->assertSame(VatStatus::General, $profile->vat_status);
            $this->assertSame('HU', $profile->headquarters_country);
            $this->assertSame('1051', $profile->headquarters_postal_code);
            $this->assertSame('Budapest', $profile->headquarters_city);
            $this->assertSame('Nador', $profile->headquarters_street_name);
            $this->assertSame('utca', $profile->headquarters_street_type);
            $this->assertSame('12', $profile->headquarters_house_number);
            $this->assertSame('1051 Budapest, Pf. 10.', $profile->mailing_address);
            $this->assertSame('OTP Bank', $profile->bank_name);
            $this->assertSame('11700001-20000000-00000000', $profile->bank_account);
            $this->assertSame('HU42117730161111222233334444', $profile->iban);
            $this->assertSame('OTPVHUHB', $profile->swift);
            $this->assertSame('Kapcsolat Bela', $profile->contact_name);
            $this->assertSame('contact@example.test', $profile->contact_email);
            $this->assertSame('+36301234567', $profile->contact_phone);
            $this->assertSame('billing@example.test', $profile->invoice_notification_email);
            $this->assertSame(PaymentMethod::Cash, $profile->default_payment_method);
            $this->assertSame(14, $profile->default_payment_terms_days);
        });

        $sessionSelection = session(TenantSelector::SESSION_KEY);
        $this->assertIsArray($sessionSelection);
        $this->assertSame($tenant->id, $sessionSelection['tenant_id'] ?? null);

        Event::assertDispatched(TenantCreated::class, static fn (TenantCreated $event): bool => $event->tenantId === $tenant->id
            && $event->userId === $user->id
            && $event->countryCode === 'HU');
        Event::assertDispatched(TenantSwitched::class, static fn (TenantSwitched $event): bool => $event->tenantId === $tenant->id
            && $event->userId === $user->id);
    }

    public function test_non_hungarian_registration_sets_country_currency_and_timezone(): void
    {
        Notification::fake();

        $response = $this->post(route('register.store'), [
            'plan' => 'starter',
            'country_code' => 'DE',
            'company_type' => 'sole_proprietor',
            'legal_name' => 'Mueller Handel e.K.',
            'eu_vat_number' => 'DE123456789',
            'registration_number' => 'HRA 12345',
            'vat_status' => 'general',
            'headquarters_postal_code' => '10115',
            'headquarters_city' => 'Berlin',
            'headquarters_street_name' => 'Friedrichstrasse 10',
            'bank_name' => 'Deutsche Bank',
            'iban' => 'DE89370400440532013000',
            'swift' => 'COBADEFFXXX',
            'name' => 'Max Mueller',
            'email' => 'max@mueller.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'max@mueller.test')->firstOrFail();
        $this->assertSame('Europe/Berlin', $user->timezone);
        $this->assertNull($user->newsletter_consent_at);

        $tenant = Tenant::query()->where('name', 'Mueller Handel e.K.')->firstOrFail();
        $this->assertSame('DE', $tenant->country_code);
        $this->assertSame('EUR', $tenant->currency_code);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function () use ($user, $tenant): void {
            $profile = TenantProfile::query()->where('tenant_id', $tenant->id)->firstOrFail();
            $this->assertSame(CompanyType::SoleProprietor, $profile->company_type);
            $this->assertSame('DE', $profile->headquarters_country);
            $this->assertNull($profile->headquarters_street_type);
            $this->assertNull($profile->group_tax_number);
            $this->assertNull($profile->statistical_code);
            $this->assertSame('Max Mueller', $profile->contact_name);
            $this->assertSame('max@mueller.test', $profile->contact_email);
            $this->assertSame('max@mueller.test', $profile->invoice_notification_email);
            $this->assertSame(PaymentMethod::Transfer, $profile->default_payment_method);
            $this->assertSame(8, $profile->default_payment_terms_days);
            $this->assertTrue($this->app->make(TenantPermissions::class)->hasRole($user, SystemRole::Owner));
        });
    }

    public function test_unverified_registered_owner_verifies_email_before_two_factor_enforcement(): void
    {
        Notification::fake();

        $this->post(route('register.store'), $this->hungarianPayload())
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $user->markEmailAsVerified();

        $this->actingAs($user->fresh() ?? $user)
            ->get(route('dashboard'))
            ->assertRedirect(route('security.edit'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidRegistrationInputs(): iterable
    {
        yield 'missing legal consent' => [
            ['terms_accepted' => false, 'privacy_accepted' => false],
            ['terms_accepted', 'privacy_accepted'],
        ];
        yield 'missing hungarian tax number' => [
            ['tax_number' => ''],
            ['tax_number'],
        ];
        yield 'invalid hungarian tax number format' => [
            ['tax_number' => '12345'],
            ['tax_number'],
        ];
        yield 'invalid hungarian bank account format' => [
            ['bank_account' => 'invalid-giro'],
            ['bank_account'],
        ];
        yield 'invalid iban' => [
            ['iban' => 'INVALID-IBAN'],
            ['iban'],
        ];
        yield 'invalid swift' => [
            ['swift' => 'BAD'],
            ['swift'],
        ];
        yield 'invalid statistical code' => [
            ['statistical_code' => '123'],
            ['statistical_code'],
        ];
        yield 'missing hungarian address parts' => [
            ['headquarters_street_type' => '', 'headquarters_house_number' => ''],
            ['headquarters_street_type', 'headquarters_house_number'],
        ];
        yield 'invalid eu vat format for Germany' => [
            ['country_code' => 'DE', 'tax_number' => '', 'eu_vat_number' => 'DE123', 'headquarters_postal_code' => '10115'],
            ['eu_vat_number'],
        ];
        yield 'kata rejected outside Hungary' => [
            ['country_code' => 'AT', 'tax_number' => '', 'vat_status' => 'kata', 'headquarters_postal_code' => '1010'],
            ['vat_status'],
        ];
        yield 'hungarian only fields rejected outside Hungary' => [
            [
                'country_code' => 'DE',
                'tax_number' => '',
                'group_tax_number' => '12345678-5-41',
                'statistical_code' => '12345678-4791-113-01',
                'headquarters_postal_code' => '10115',
            ],
            ['group_tax_number', 'statistical_code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $expectedErrorKeys
     */
    #[DataProvider('invalidRegistrationInputs')]
    public function test_invalid_registration_data_is_rejected_without_creating_records(
        array $overrides,
        array $expectedErrorKeys,
    ): void {
        $payload = array_replace($this->hungarianPayload(), $overrides);

        $this->from(route('register'))
            ->post(route('register.store'), $payload)
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors($expectedErrorKeys);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Tenant::query()->count());
        $this->assertSame(0, TenantProfile::withoutTenantScope()->count());
    }

    public function test_tenant_profile_is_isolated_by_tenant_scope(): void
    {
        $tenantA = Tenant::create(['name' => 'Alpha']);
        $tenantB = Tenant::create(['name' => 'Beta']);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenantA->id, static function (): void {
            TenantProfile::create([
                'company_type' => 'company',
                'legal_name' => 'Alpha Kft.',
                'tax_number' => '11111111-2-41',
                'vat_status' => 'general',
                'headquarters_country' => 'HU',
                'headquarters_postal_code' => '1051',
                'headquarters_city' => 'Budapest',
                'headquarters_street_name' => 'Alpha',
                'headquarters_street_type' => 'utca',
                'headquarters_house_number' => '1',
                'contact_name' => 'Alpha User',
                'contact_email' => 'a@alpha.test',
                'invoice_notification_email' => 'a@alpha.test',
            ]);
        });

        $context->runAs($tenantB->id, function () use ($tenantA): void {
            TenantProfile::create([
                'company_type' => 'company',
                'legal_name' => 'Beta Kft.',
                'tax_number' => '22222222-2-41',
                'vat_status' => 'general',
                'headquarters_country' => 'HU',
                'headquarters_postal_code' => '1052',
                'headquarters_city' => 'Budapest',
                'headquarters_street_name' => 'Beta',
                'headquarters_street_type' => 'utca',
                'headquarters_house_number' => '2',
                'contact_name' => 'Beta User',
                'contact_email' => 'b@beta.test',
                'invoice_notification_email' => 'b@beta.test',
            ]);

            $profiles = TenantProfile::query()->get();
            $this->assertCount(1, $profiles);
            $this->assertSame('Beta Kft.', $profiles->first()?->legal_name);
            $this->assertNull(TenantProfile::query()->where('tenant_id', $tenantA->id)->first());
        });

        $context->clear();
        $this->expectException(MissingTenantContext::class);
        TenantProfile::query()->count();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function hungarianPayload(array $overrides = []): array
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
            'phone' => '+36201112222',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ], $overrides);
    }
}
