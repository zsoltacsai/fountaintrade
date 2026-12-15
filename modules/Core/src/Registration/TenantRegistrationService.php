<?php

declare(strict_types=1);

namespace FountainTrade\Core\Registration;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final readonly class TenantRegistrationService implements TenantRegistration
{
    public const string PLAN_SOURCE = 'registration';

    public function __construct(
        private CountryRepository $countries,
        private LocaleRegistry $locales,
        private ManagesTenantContext $tenantContext,
        private TenantRoleManager $roles,
        private TenantSelector $selector,
        private DatabaseManager $database,
        private Dispatcher $events,
        private ConfigRepository $config,
        private AuditLog $audit,
        private DpaAcceptances $dpa,
        private Entitlements $entitlements,
        private PlanRepository $plans,
        private FeatureFlags $features,
        private UnverifiedRegistrationPolicy $unverified,
    ) {}

    public function register(array $input): User
    {
        $normalized = $this->normalize($input);
        $countryCode = $normalized['country_code'];
        $country = $this->countries->find($countryCode);

        $validated = $this->validate($normalized, $countryCode, $country);
        $planSlug = (string) $validated['plan'];
        $referralCode = $this->activeReferralCode($normalized['referral_code'] ?? null);

        if (! $country instanceof CountryData) {
            throw ValidationException::withMessages([
                'country_code' => [__('validation.exists', ['attribute' => __('validation.attributes.country_code')])],
            ]);
        }

        $now = CarbonImmutable::now();
        $termsVersion = $this->legalVersion('terms_version');
        $privacyVersion = $this->legalVersion('privacy_version');
        $userLocale = $this->resolveUserLocale($validated['locale'] ?? null);
        $tenantLocale = $this->locales->isSupported($country->defaultLocale)
            ? $country->defaultLocale
            : ($userLocale ?? $this->locales->defaultLocale());
        $timezone = $this->nullableString($validated['timezone'] ?? null) ?? $country->defaultTimezone;

        /** @var array{user: User, tenant: Tenant} $created */
        $created = $this->guardingUniqueness(fn (): array => $this->database->transaction(function () use (
            $validated,
            $country,
            $now,
            $termsVersion,
            $privacyVersion,
            $userLocale,
            $tenantLocale,
            $timezone,
            $planSlug,
        ): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $this->nullableString($validated['phone'] ?? null),
                'password' => $validated['password'],
                'locale' => $userLocale,
                'timezone' => $timezone,
                'terms_accepted_at' => $now,
                'terms_version' => $termsVersion,
                'privacy_accepted_at' => $now,
                'privacy_version' => $privacyVersion,
                'newsletter_consent_at' => filter_var($validated['newsletter_consent'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    ? $now
                    : null,
            ]);

            $user->forceFill(['registration_expires_at' => $this->unverified->expiresAt($now)])->save();

            $shortName = $this->nullableString($validated['short_name'] ?? null);
            $legalName = (string) $validated['legal_name'];

            $tenant = Tenant::create([
                'name' => $shortName ?? $legalName,
                'country_code' => $country->code,
                'currency_code' => $country->defaultCurrency,
                'status' => TenantStatus::Active,
                'settings' => ['locale' => $tenantLocale],
            ]);

            $this->tenantContext->runAs($tenant->id, function () use ($validated, $user, $tenant, $country, $now, $timezone): void {
                $isHungary = $country->code === 'HU';

                TenantProfile::create([
                    'company_type' => $validated['company_type'],
                    'legal_name' => $validated['legal_name'],
                    'short_name' => $this->nullableString($validated['short_name'] ?? null),
                    'tax_number' => $this->nullableString($validated['tax_number'] ?? null),
                    'group_tax_number' => $isHungary ? $this->nullableString($validated['group_tax_number'] ?? null) : null,
                    'eu_vat_number' => $this->nullableString($validated['eu_vat_number'] ?? null),
                    'registration_number' => $this->nullableString($validated['registration_number'] ?? null),
                    'statistical_code' => $isHungary ? $this->nullableString($validated['statistical_code'] ?? null) : null,
                    'vat_status' => $validated['vat_status'],
                    'headquarters_country' => $validated['headquarters_country'],
                    'headquarters_postal_code' => $validated['headquarters_postal_code'],
                    'headquarters_city' => $validated['headquarters_city'],
                    'headquarters_street_name' => $validated['headquarters_street_name'],
                    'headquarters_street_type' => $this->nullableString($validated['headquarters_street_type'] ?? null),
                    'headquarters_house_number' => $this->nullableString($validated['headquarters_house_number'] ?? null),
                    'headquarters_state' => $this->nullableString($validated['headquarters_state'] ?? null),
                    'mailing_address' => $this->nullableString($validated['mailing_address'] ?? null),
                    'bank_name' => $this->nullableString($validated['bank_name'] ?? null),
                    'bank_account' => $this->nullableString($validated['bank_account'] ?? null),
                    'iban' => $this->nullableString($validated['iban'] ?? null),
                    'swift' => $this->nullableString($validated['swift'] ?? null),
                    'contact_name' => $this->nullableString($validated['contact_name'] ?? null) ?? $user->name,
                    'contact_email' => $this->nullableString($validated['contact_email'] ?? null) ?? $user->email,
                    'contact_phone' => $this->nullableString($validated['contact_phone'] ?? null) ?? $user->phone,
                    'invoice_notification_email' => $this->nullableString($validated['invoice_notification_email'] ?? null) ?? $user->email,
                    'default_payment_method' => $this->nullableString($validated['default_payment_method'] ?? null) ?? PaymentMethod::Transfer->value,
                    'default_payment_terms_days' => isset($validated['default_payment_terms_days']) && is_numeric($validated['default_payment_terms_days'])
                        ? (int) $validated['default_payment_terms_days']
                        : 8,
                    'timezone' => $timezone,
                ]);

                $tenant->users()->attach($user->id, [
                    'status' => TenantMembershipStatus::Active->value,
                    'joined_at' => $now,
                ]);

                $this->roles->assign($user, $this->roles->role(SystemRole::Owner->value), $user);
            });

            $this->dpa->accept($tenant->id, $user->id, $userLocale ?? $tenantLocale, DpaAcceptances::SOURCE_REGISTRATION);

            $this->entitlements->assignPlanForTenant($tenant->id, $planSlug, [], 'user:'.$user->id, self::PLAN_SOURCE);

            return ['user' => $user, 'tenant' => $tenant];
        }));

        $this->entitlements->forget($created['tenant']->id);

        $this->audit->record(new AuditEntry(
            action: 'tenant.profile.created',
            tenantId: $created['tenant']->id,
            actorId: $created['user']->id,
            subjectType: 'tenant_profile',
            subjectId: $created['tenant']->id,
            context: [
                'company_type' => $validated['company_type'],
                'country_code' => $created['tenant']->country_code,
                'vat_status' => $validated['vat_status'],
                'has_tax_number' => isset($validated['tax_number']) && is_string($validated['tax_number']) && $validated['tax_number'] !== '',
            ],
            occurredAt: $now,
        ));

        $this->events->dispatch(new TenantCreated(
            tenantId: $created['tenant']->id,
            userId: $created['user']->id,
            countryCode: $created['tenant']->country_code,
            occurredAt: $now,
            planSlug: $planSlug,
            referralCode: $referralCode,
        ));

        return $created['user'];
    }

    public function activateSession(Request $request, User $user): void
    {
        $candidates = $this->selector->selectableTenants($user, 2);

        if ($candidates->count() === 1) {
            $this->selector->select($request, $user, $candidates->firstOrFail());
        }
    }

    public function viewData(?string $referralCode = null): array
    {
        $activeReferralCode = $this->activeReferralCode($referralCode);

        return [
            'plans' => $this->planOptions(),
            'referral' => ['active' => $activeReferralCode !== null, 'code' => $activeReferralCode],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'countries' => array_map(
                static fn (CountryData $country): array => [
                    'code' => $country->code,
                    'name_hu' => $country->nameHu,
                    'name_en' => $country->nameEn,
                    'default_currency' => $country->defaultCurrency,
                    'default_locale' => $country->defaultLocale,
                    'default_timezone' => $country->defaultTimezone,
                    'capability_level' => $country->capabilityLevel->value,
                    'tax_id_format' => $country->taxIdFormat,
                    'address_format' => $country->addressFormat,
                ],
                $this->countries->all(),
            ),
            'companyTypes' => array_map(static fn (CompanyType $type): string => $type->value, CompanyType::cases()),
            'vatStatuses' => array_map(static fn (VatStatus $status): string => $status->value, VatStatus::cases()),
            'paymentMethods' => array_map(static fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()),
            'legalVersions' => [
                'terms' => $this->legalVersion('terms_version'),
                'privacy' => $this->legalVersion('privacy_version'),
                'dpa' => $this->dpa->currentVersion(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>&array{country_code: string}
     */
    private function normalize(array $input): array
    {
        $countryCode = strtoupper(trim((string) ($input['country_code'] ?? 'HU')));

        if ($countryCode === '') {
            $countryCode = 'HU';
        }

        $input['country_code'] = $countryCode;

        $headquartersCountry = strtoupper(trim((string) ($input['headquarters_country'] ?? '')));
        $input['headquarters_country'] = $headquartersCountry === '' ? $countryCode : $headquartersCountry;

        foreach (['email', 'contact_email', 'invoice_notification_email'] as $emailField) {
            if (isset($input[$emailField]) && is_string($input[$emailField])) {
                $trimmed = Str::lower(trim($input[$emailField]));
                $input[$emailField] = $trimmed === '' ? null : $trimmed;
            }
        }

        foreach (['eu_vat_number', 'iban'] as $compactUpperField) {
            if (isset($input[$compactUpperField]) && is_string($input[$compactUpperField])) {
                $cleaned = strtoupper((string) preg_replace('/\s+/', '', trim($input[$compactUpperField])));
                $input[$compactUpperField] = $cleaned === '' ? null : $cleaned;
            }
        }

        if (isset($input['swift']) && is_string($input['swift'])) {
            $cleanedSwift = strtoupper(trim($input['swift']));
            $input['swift'] = $cleanedSwift === '' ? null : $cleanedSwift;
        }

        foreach ([
            'phone',
            'timezone',
            'short_name',
            'tax_number',
            'group_tax_number',
            'registration_number',
            'statistical_code',
            'headquarters_street_type',
            'headquarters_house_number',
            'headquarters_state',
            'mailing_address',
            'bank_name',
            'bank_account',
            'contact_name',
            'contact_phone',
            'default_payment_method',
        ] as $optionalField) {
            if (isset($input[$optionalField]) && is_string($input[$optionalField])) {
                $trimmed = trim($input[$optionalField]);
                $input[$optionalField] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (isset($input['plan']) && is_string($input['plan'])) {
            $input['plan'] = Str::lower(trim($input['plan']));
        }

        if (isset($input['default_payment_terms_days']) && $input['default_payment_terms_days'] === '') {
            $input['default_payment_terms_days'] = null;
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input, string $countryCode, ?CountryData $country): array
    {
        $isHungary = $countryCode === 'HU';

        $taxNumberRules = $isHungary
            ? ['required', 'string', 'max:64', 'regex:/^\d{8}-\d-\d{2}$/']
            : ['nullable', 'string', 'max:64'];

        if (! $isHungary && $country instanceof CountryData) {
            $localTaxPattern = $country->taxIdFormat['domestic_pattern']
                ?? $country->taxIdFormat['ein_pattern']
                ?? $country->taxIdFormat['vat_pattern']
                ?? null;

            if (is_string($localTaxPattern) && $localTaxPattern !== '') {
                $taxNumberRules[] = 'regex:/'.str_replace('/', '\/', $localTaxPattern).'/';
            }
        }

        $euVatRules = ['nullable', 'string', 'max:32'];

        if ($country instanceof CountryData && is_string($euVatPattern = $country->taxIdFormat['eu_vat_pattern'] ?? null) && $euVatPattern !== '') {
            $euVatRules[] = 'regex:/'.str_replace('/', '\/', $euVatPattern).'/';
        }

        $postalRules = ['required', 'string', 'max:20'];

        if ($country instanceof CountryData && is_string($postalPattern = $country->addressFormat['postal_code_pattern'] ?? null) && $postalPattern !== '') {
            $postalRules[] = 'regex:/'.str_replace('/', '\/', $postalPattern).'/';
        }

        $requiresState = $country instanceof CountryData && (($country->addressFormat['requires_state'] ?? false) === true);

        $vatStatusRules = ['required', 'string', Rule::enum(VatStatus::class)];
        $selectablePlans = array_map(static fn (PlanData $plan): string => $plan->slug, $this->selectablePlans());

        if (! $isHungary) {
            $vatStatusRules[] = Rule::notIn([VatStatus::Kata->value]);
        }

        $bankAccountRules = $isHungary
            ? ['nullable', 'string', 'max:64', 'regex:/^(?:\d{8}-\d{8}(?:-\d{8})?|\d{16}|\d{24})$/']
            : ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-\s]{4,64}$/'];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['sometimes', 'nullable', 'string', Rule::in($this->locales->supportedCodes())],
            'timezone' => ['nullable', 'string', 'timezone:all', 'max:64'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'country_code' => ['required', 'string', 'size:2', Rule::exists('core_countries', 'code')],
            'plan' => ['required', 'string', Rule::in($selectablePlans)],
            'company_type' => ['required', 'string', Rule::enum(CompanyType::class)],
            'legal_name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:120'],
            'tax_number' => $taxNumberRules,
            'group_tax_number' => $isHungary ? ['nullable', 'string', 'max:64', 'regex:/^\d{8}-\d-\d{2}$/'] : ['nullable', 'string', 'max:64'],
            'eu_vat_number' => $euVatRules,
            'registration_number' => ['nullable', 'string', 'max:64'],
            'statistical_code' => $isHungary ? ['nullable', 'string', 'max:32', 'regex:/^(?:\d{8}-\d{4}-\d{3}-\d{2}|\d{17})$/'] : ['nullable', 'string', 'max:32'],
            'vat_status' => $vatStatusRules,
            'headquarters_country' => ['required', 'string', 'size:2', Rule::exists('core_countries', 'code')],
            'headquarters_postal_code' => $postalRules,
            'headquarters_city' => ['required', 'string', 'max:120'],
            'headquarters_street_name' => ['required', 'string', 'max:150'],
            'headquarters_street_type' => $isHungary ? ['required', 'string', 'max:64'] : ['nullable', 'string', 'max:64'],
            'headquarters_house_number' => $isHungary ? ['required', 'string', 'max:64'] : ['nullable', 'string', 'max:64'],
            'headquarters_state' => $requiresState ? ['required', 'string', 'max:64'] : ['nullable', 'string', 'max:64'],
            'mailing_address' => ['nullable', 'string', 'max:500'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account' => $bankAccountRules,
            'iban' => ['nullable', 'string', 'max:34', 'regex:/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/'],
            'swift' => ['nullable', 'string', 'max:11', 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'invoice_notification_email' => ['nullable', 'string', 'email', 'max:255'],
            'default_payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'default_payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'terms_accepted' => ['required', 'accepted'],
            'privacy_accepted' => ['required', 'accepted'],
            'newsletter_consent' => ['nullable', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($input, $isHungary): void {
            if ($isHungary) {
                return;
            }

            foreach (['group_tax_number', 'statistical_code'] as $hungarianField) {
                if (($input[$hungarianField] ?? null) !== null) {
                    $validator->errors()->add($hungarianField, __('core::registration.errors.hungarian_only_field'));
                }
            }
        });

        /** @var array<string, mixed> $validated */
        $validated = $validator->validate();

        return $validated;
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    private function guardingUniqueness(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => [__('validation.unique', ['attribute' => __('validation.attributes.email')])],
            ]);
        }
    }

    /**
     * @return list<PlanData>
     */
    private function selectablePlans(): array
    {
        $configured = $this->config->get('core_tenancy.registration.plans', []);
        $allowed = is_array($configured) ? array_values(array_filter($configured, is_string(...))) : [];

        return array_values(array_filter(
            $this->plans->public(),
            static fn (PlanData $plan): bool => in_array($plan->slug, $allowed, true),
        ));
    }

    /**
     * @return list<array{slug: string, name_hu: string, name_en: string, description_hu: string, description_en: string, limits: array<string, int|null>, modules: list<string>}>
     */
    private function planOptions(): array
    {
        return array_map(static fn (PlanData $plan): array => [
            'slug' => $plan->slug,
            'name_hu' => $plan->nameHu,
            'name_en' => $plan->nameEn,
            'description_hu' => $plan->descriptionHu,
            'description_en' => $plan->descriptionEn,
            'limits' => array_intersect_key($plan->defaultLimits, array_flip(['users', 'locations', 'products'])),
            'modules' => $plan->defaultModules,
        ], $this->selectablePlans());
    }

    private function activeReferralCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $code = Str::lower(trim($value));

        if (preg_match('/^[a-z0-9]{12}$/', $code) !== 1) {
            return null;
        }

        $flag = $this->config->get('core_tenancy.registration.referral_flag');

        if (! is_string($flag) || $flag === '' || ! $this->features->defined($flag) || ! $this->features->active($flag, FeatureContext::platform())) {
            return null;
        }

        return $code;
    }

    private function resolveUserLocale(mixed $locale): ?string
    {
        if (is_string($locale) && $this->locales->isSupported($locale)) {
            return $locale;
        }

        $active = app()->getLocale();

        return $this->locales->isSupported($active) ? $active : null;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function legalVersion(string $key): string
    {
        $value = $this->config->get('core_tenancy.legal.'.$key, '2026-11');

        return is_string($value) && $value !== '' ? $value : '2026-11';
    }
}
