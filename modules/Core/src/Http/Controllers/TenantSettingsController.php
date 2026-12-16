<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use DateTimeZone;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\I18n\LocaleData;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\UpdateTenantProfileRequest;
use FountainTrade\Core\Http\Requests\UpdateTenantSettingsRequest;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;
use FountainTrade\Core\Tenancy\TenantProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class TenantSettingsController
{
    use ChoosesResponseFormat;

    public function __construct(
        private TenantContext $tenantContext,
        private AuditLog $audit,
        private TenantProfileService $profiles,
        private TenantPermissions $permissions,
        private LocaleRegistry $locales,
        private PersonalDataAccessLog $accessLog,
        private CountryRepository $countries,
        private TenantDefaultCountry $defaultCountry,
    ) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.settings.view');

        $tenant = $this->tenant();

        if ($this->wantsJson($request)) {
            return response()->json(['tenant' => $this->serializeTenant($tenant)]);
        }

        $actor = $request->user();
        $profile = $this->profiles->current();

        if ($profile instanceof TenantProfile) {
            $this->accessLog->record(new PersonalDataAccess(
                kind: PersonalDataAccessKind::Viewed,
                subjectType: 'core_tenant_profile',
                subjectId: $tenant->id,
                count: 1,
                purpose: 'workspace_settings',
                fields: ['identity', 'contact', 'address', 'bank'],
            ));
        }

        return Inertia::render('core/TenantSettings', [
            'tenant' => $this->serializeTenant($tenant),
            'countries' => $this->countryOptions(),
            'profile' => $profile instanceof TenantProfile ? self::serializeProfile($profile) : null,
            'locales' => array_values(array_map(
                static fn (LocaleData $locale): array => ['code' => $locale->code, 'name' => $locale->nativeName],
                $this->locales->all(),
            )),
            'timezones' => DateTimeZone::listIdentifiers(DateTimeZone::ALL),
            'paymentMethods' => array_map(static fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()),
            'canManage' => $actor instanceof User && $this->permissions->allows($actor, 'core.settings.manage'),
        ]);
    }

    public function update(UpdateTenantSettingsRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.settings.manage');

        /** @var array{name: string, locale?: string|null, default_country?: string|null} $validated */
        $validated = $request->validated();

        $tenant = $this->tenant();
        $settings = $tenant->settings ?? [];
        $previousName = $tenant->name;
        $previousLocale = $settings['locale'] ?? null;
        $previousDefaultCountry = $settings[TenantDefaultCountry::SETTING] ?? null;

        if (($validated['locale'] ?? null) === null) {
            unset($settings['locale']);
        } else {
            $settings['locale'] = $validated['locale'];
        }

        if (array_key_exists('default_country', $validated)) {
            if ($validated['default_country'] === null) {
                unset($settings[TenantDefaultCountry::SETTING]);
            } else {
                $settings[TenantDefaultCountry::SETTING] = $validated['default_country'];
            }
        }

        $tenant->forceFill(['name' => $validated['name'], 'settings' => $settings])->save();

        $actor = $request->user();

        $this->audit->record(new AuditEntry(
            action: 'tenant.settings.updated',
            tenantId: $tenant->id,
            actorId: $actor instanceof User ? $actor->id : null,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            context: [
                'previous_name' => $previousName,
                'name' => $tenant->name,
                'previous_locale' => $previousLocale,
                'locale' => $settings['locale'] ?? null,
                'previous_default_country' => $previousDefaultCountry,
                'default_country' => $settings[TenantDefaultCountry::SETTING] ?? null,
            ],
        ));

        if ($this->wantsJson($request)) {
            return response()->json(['tenant' => $this->serializeTenant($tenant)]);
        }

        $this->toast('success', __('core::tenant-settings.saved'));

        return back();
    }

    public function updateProfile(UpdateTenantProfileRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.settings.manage');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $profile = $this->profiles->update($actor, $request->validated());

        if (! $profile instanceof TenantProfile) {
            abort(404);
        }

        if ($this->wantsJson($request)) {
            return response()->json(['profile' => self::serializeProfile($profile)]);
        }

        $this->toast('success', __('core::tenant-settings.profile_saved'));

        return back();
    }

    private function tenant(): Tenant
    {
        $tenantId = $this->tenantContext->currentTenantId();
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return $tenant;
    }

    /**
     * @return array{id: int, name: string, slug: string, country_code: string, currency_code: string, locale: string|null, default_country: string|null, effective_default_country: string}
     */
    private function serializeTenant(Tenant $tenant): array
    {
        $locale = $tenant->settings['locale'] ?? null;
        $defaultCountry = $tenant->settings[TenantDefaultCountry::SETTING] ?? null;

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'country_code' => $tenant->country_code,
            'currency_code' => $tenant->currency_code,
            'locale' => is_string($locale) ? $locale : null,
            'default_country' => is_string($defaultCountry) ? $defaultCountry : null,
            'effective_default_country' => $this->defaultCountry->forTenant($tenant->id),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function countryOptions(): array
    {
        $hungarian = app()->getLocale() === 'hu';

        return array_map(
            static fn (CountryData $country): array => [
                'value' => $country->code,
                'label' => $hungarian ? $country->nameHu : $country->nameEn,
            ],
            $this->countries->all(),
        );
    }

    /**
     * @return array{legal_name: string, short_name: string|null, contact_name: string, contact_email: string, contact_phone: string|null, invoice_notification_email: string, default_payment_method: string, default_payment_terms_days: int, timezone: string}
     */
    private static function serializeProfile(TenantProfile $profile): array
    {
        return [
            'legal_name' => $profile->legal_name,
            'short_name' => $profile->short_name,
            'contact_name' => $profile->contact_name,
            'contact_email' => $profile->contact_email,
            'contact_phone' => $profile->contact_phone,
            'invoice_notification_email' => $profile->invoice_notification_email,
            'default_payment_method' => $profile->default_payment_method->value,
            'default_payment_terms_days' => $profile->default_payment_terms_days,
            'timezone' => $profile->timezone,
        ];
    }
}
