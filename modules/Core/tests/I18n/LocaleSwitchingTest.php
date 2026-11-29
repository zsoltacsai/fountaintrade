<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n;

use App\Models\User;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\I18n\TranslationCatalog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\I18n\RequestLocaleResolver;
use FountainTrade\Core\Models\Country;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LocaleSwitchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_resolves_i18n_contracts(): void
    {
        $this->assertInstanceOf(LocaleRegistry::class, $this->app->make(LocaleRegistry::class));
        $this->assertInstanceOf(LocaleResolver::class, $this->app->make(LocaleResolver::class));
        $this->assertInstanceOf(IntlFormatter::class, $this->app->make(IntlFormatter::class));
        $this->assertInstanceOf(TranslationCatalog::class, $this->app->make(TranslationCatalog::class));
    }

    public function test_authenticated_user_can_switch_locale_and_preference_persists(): void
    {
        $user = User::factory()->create(['locale' => null]);

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'hu'])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertSame('hu', $user->locale);
        $this->assertSame('hu', App::getLocale());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<html lang="hu"', false)
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('i18n.locale', 'hu')
                ->where('i18n.intlLocale', 'hu-HU')
                ->where('i18n.fallbackLocale', 'en')
                ->has('i18n.locales', 2),
            );

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertSame('en', $user->locale);
        $this->assertSame('en', App::getLocale());
    }

    public function test_guest_can_switch_locale_via_session(): void
    {
        $this->from(route('home'))
            ->post(route('locale.update'), ['locale' => 'hu'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('locale', 'hu');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="hu"', false)
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('i18n.locale', 'hu')
                ->where('i18n.intlLocale', 'hu-HU'),
            );
    }

    public function test_guest_locale_is_resolved_from_route_parameter_when_supported(): void
    {
        Route::middleware('web')->get('/_test/{locale}/i18n-ping', fn (): array => [
            'locale' => App::getLocale(),
        ]);

        $this->getJson('/_test/hu/i18n-ping')
            ->assertOk()
            ->assertExactJson(['locale' => 'hu']);

        $this->getJson('/_test/fr/i18n-ping')
            ->assertOk()
            ->assertExactJson(['locale' => 'en']);
    }

    public function test_user_locale_is_independent_of_tenant_country(): void
    {
        $this->seed(CountryVatSeeder::class);

        $romanianTenant = Tenant::query()->create([
            'name' => 'Bucharest Shop',
            'country_code' => 'RO',
            'currency_code' => 'RON',
        ]);

        $hungarianTenant = Tenant::query()->create([
            'name' => 'Budapest Shop',
            'country_code' => 'HU',
            'currency_code' => 'HUF',
        ]);

        $hungarianUser = User::factory()->create(['locale' => 'hu']);
        $englishUser = User::factory()->create(['locale' => 'en']);
        $unsetUser = User::factory()->create(['locale' => null]);

        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs((string) $romanianTenant->id, function () use ($hungarianUser): void {
            $this->actingAs($hungarianUser)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'hu'));
        });

        $context->runAs((string) $hungarianTenant->id, function () use ($englishUser, $unsetUser): void {
            $this->actingAs($englishUser)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'en'));

            $this->actingAs($unsetUser)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'hu'));
        });
    }

    public function test_tenant_locale_is_cached_and_invalidated_when_the_tenant_changes(): void
    {
        $this->seed(CountryVatSeeder::class);

        $tenant = Tenant::query()->create(['name' => 'Budapest Shop', 'country_code' => 'HU', 'currency_code' => 'HUF']);
        $user = User::factory()->create(['locale' => null]);
        $context = $this->app->make(ManagesTenantContext::class);
        $cacheKey = RequestLocaleResolver::tenantCacheKey((string) $tenant->id);

        $assertLocale = function (string $expected) use ($context, $tenant, $user): void {
            $context->runAs((string) $tenant->id, function () use ($expected, $user): void {
                $this->actingAs($user)
                    ->get(route('dashboard'))
                    ->assertOk()
                    ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', $expected));
            });
        };

        $this->assertFalse(Cache::has($cacheKey));
        $assertLocale('hu');
        $this->assertSame('hu', Cache::get($cacheKey));

        DB::table('tenants')->where('id', $tenant->id)->update(['settings' => json_encode(['locale' => 'en'], JSON_THROW_ON_ERROR)]);
        $assertLocale('hu');

        $tenant->refresh()->forceFill(['settings' => ['locale' => 'en']])->save();
        $this->assertFalse(Cache::has($cacheKey));
        $assertLocale('en');

        $tenant->delete();
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_country_default_locale_change_invalidates_cached_tenant_locales(): void
    {
        $this->seed(CountryVatSeeder::class);

        $tenant = Tenant::query()->create(['name' => 'Bucharest Shop', 'country_code' => 'RO', 'currency_code' => 'RON']);
        $otherTenant = Tenant::query()->create(['name' => 'Budapest Shop', 'country_code' => 'HU', 'currency_code' => 'HUF']);
        $resolver = $this->app->make(LocaleResolver::class);

        $this->assertNull($resolver->forTenant((string) $tenant->id));
        $this->assertSame('hu', $resolver->forTenant((string) $otherTenant->id));
        $this->assertTrue(Cache::has(RequestLocaleResolver::tenantCacheKey((string) $tenant->id)));

        Country::query()->findOrFail('RO')->update(['default_locale' => 'en']);

        $this->assertFalse(Cache::has(RequestLocaleResolver::tenantCacheKey((string) $tenant->id)));
        $this->assertTrue(Cache::has(RequestLocaleResolver::tenantCacheKey((string) $otherTenant->id)));
        $this->assertSame('en', $resolver->forTenant((string) $tenant->id));
    }

    public function test_accept_language_header_negotiates_supported_locale(): void
    {
        $this->withHeaders(['Accept-Language' => 'hu-HU,hu;q=0.9,en;q=0.8'])
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'hu'));

        $this->withHeaders(['Accept-Language' => 'fr-FR,de;q=0.9,hu;q=0.5'])
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'hu'));

        $this->withHeaders(['Accept-Language' => 'fr-FR,de;q=0.9'])
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('i18n.locale', 'en'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLocales(): iterable
    {
        yield 'empty' => [''];
        yield 'unsupported' => ['de'];
        yield 'variant' => ['en_US'];
        yield 'path traversal' => ['../hu'];
        yield 'deep traversal' => ['hu/../../etc/passwd'];
    }

    #[DataProvider('invalidLocales')]
    public function test_invalid_locale_is_rejected_and_does_not_mutate_state(mixed $invalidLocale): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->postJson(route('locale.update'), ['locale' => $invalidLocale])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale');

        $this->assertSame('en', $user->fresh()?->locale);
        $this->assertSame('en', App::getLocale());
    }

    public function test_validation_messages_follow_the_active_locale(): void
    {
        $this->actingAs(User::factory()->create(['locale' => 'hu']))
            ->postJson(route('locale.update'), ['locale' => 'de'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locale.0', 'A kiválasztott nyelv érvénytelen.');

        $this->actingAs(User::factory()->create(['locale' => 'en']))
            ->postJson(route('locale.update'), [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locale.0', 'The language field is required.');
    }

    public function test_json_locale_switch_returns_localized_confirmation(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->postJson(route('locale.update'), ['locale' => 'hu'])
            ->assertOk()
            ->assertExactJson([
                'locale' => 'hu',
                'intlLocale' => 'hu-HU',
                'message' => 'A nyelvi beállítás frissítve.',
            ]);
    }

    public function test_profile_update_persists_locale_preference(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'locale' => 'hu',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('hu', $user->fresh()?->locale);
        $this->assertSame('hu', App::getLocale());
    }
}
