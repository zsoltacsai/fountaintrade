<script setup lang="ts">
import { Head, useForm, useHttp } from '@inertiajs/vue3';
import { Building2, Gift, Layers, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PostalCityChoices from '@/components/PostalCityChoices.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { usePostalCityAutofill } from '@/composables/usePostalCityAutofill';
import { dpa, login, privacy, terms } from '@/routes';
import { taxpayerLookup } from '@/routes/core/registration';
import { store } from '@/routes/register';

type CountryOption = {
    code: string;
    name_hu: string;
    name_en: string;
    default_currency: string;
    default_locale: string;
    default_timezone: string;
    capability_level: string;
    tax_id_format: Record<string, unknown>;
    address_format: Record<string, unknown>;
};

type PlanOption = {
    slug: string;
    name_hu: string;
    name_en: string;
    description_hu: string;
    description_en: string;
    limits: Record<string, number | null>;
    modules: string[];
};

type TaxpayerPayload = {
    tax_number: string;
    legal_name: string;
    short_name: string | null;
    company_type: string | null;
    vat_status: string | null;
    group_tax_number: string | null;
    eu_vat_number: string | null;
    headquarters_country: string;
    headquarters_postal_code: string | null;
    headquarters_city: string | null;
    headquarters_street_name: string | null;
    headquarters_street_type: string | null;
    headquarters_house_number: string | null;
};

type TaxpayerLookupResponse = {
    status: 'found' | 'not_found' | 'not_configured' | 'unavailable';
    message: string | null;
    taxpayer: TaxpayerPayload | null;
};

const props = defineProps<{
    passwordRules: string;
    countries: CountryOption[];
    companyTypes: string[];
    vatStatuses: string[];
    paymentMethods: string[];
    plans: PlanOption[];
    referral: {
        active: boolean;
        code: string | null;
    };
    legalVersions: {
        terms: string;
        privacy: string;
        dpa: string;
    };
}>();

defineOptions({
    layout: {
        title: 'auth.register.title',
        description: 'auth.register.description',
        maxWidth: '3xl',
    },
});

const { t, locale } = useI18n();

const defaultCountryCode = computed((): string => {
    const hu = props.countries.find((country) => country.code === 'HU');

    return hu?.code ?? props.countries[0]?.code ?? 'HU';
});

const initialCountry = computed((): CountryOption | undefined =>
    props.countries.find(
        (country) => country.code === defaultCountryCode.value,
    ),
);

const form = useForm({
    plan: '',
    referral_code: props.referral.code ?? '',
    country_code: defaultCountryCode.value,
    company_type: props.companyTypes[1] ?? props.companyTypes[0] ?? 'company',
    legal_name: '',
    short_name: '',
    tax_number: '',
    group_tax_number: '',
    eu_vat_number: '',
    registration_number: '',
    statistical_code: '',
    vat_status: props.vatStatuses[0] ?? 'general',
    headquarters_country: defaultCountryCode.value,
    headquarters_postal_code: '',
    headquarters_city: '',
    headquarters_street_name: '',
    headquarters_street_type: '',
    headquarters_house_number: '',
    headquarters_state: '',
    mailing_address: '',
    bank_name: '',
    bank_account: '',
    iban: '',
    swift: '',
    default_payment_method: props.paymentMethods[0] ?? 'transfer',
    default_payment_terms_days: '8',
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    contact_name: '',
    contact_email: '',
    contact_phone: '',
    invoice_notification_email: '',
    timezone: initialCountry.value?.default_timezone ?? 'Europe/Budapest',
    locale: locale.value,
    terms_accepted: false,
    privacy_accepted: false,
    newsletter_consent: false,
});

const lookupHttp = useHttp<{ tax_number: string }, TaxpayerLookupResponse>({
    tax_number: '',
});

const lookupStatus = ref<{
    variant: 'default' | 'destructive';
    message: string;
} | null>(null);

const selectedCountry = computed((): CountryOption | undefined =>
    props.countries.find((country) => country.code === form.country_code),
);

const isHungary = computed((): boolean => form.country_code === 'HU');

const requiresState = computed(
    (): boolean =>
        selectedCountry.value?.address_format?.requires_state === true,
);

const availableVatStatuses = computed((): string[] =>
    isHungary.value
        ? props.vatStatuses
        : props.vatStatuses.filter((status) => status !== 'kata'),
);

const sortedCountries = computed((): CountryOption[] => {
    return [...props.countries].sort((a, b) => {
        if (a.code === 'HU') {
            return -1;
        }
        if (b.code === 'HU') {
            return 1;
        }

        const labelA = locale.value === 'hu' ? a.name_hu : a.name_en;
        const labelB = locale.value === 'hu' ? b.name_hu : b.name_en;

        return labelA.localeCompare(labelB, locale.value);
    });
});

const countryLabel = (country: CountryOption): string =>
    `${locale.value === 'hu' ? country.name_hu : country.name_en} (${country.code})`;

const taxPlaceholder = computed((): string => {
    const format = selectedCountry.value?.tax_id_format;

    if (!format) {
        return '';
    }

    const example =
        format.domestic_example ??
        format.ein_example ??
        format.vat_example ??
        format.eu_vat_example;

    return typeof example === 'string' ? example : '';
});

const euVatPlaceholder = computed((): string => {
    const example = selectedCountry.value?.tax_id_format?.eu_vat_example;

    return typeof example === 'string' ? example : '';
});

const { candidates: cityCandidates, choose: chooseCity } =
    usePostalCityAutofill({
        country: () => form.headquarters_country,
        postalCode: () => form.headquarters_postal_code ?? '',
        city: () => form.headquarters_city ?? '',
        setCity: (value) => {
            form.headquarters_city = value;
        },
    });

watch(
    () => form.country_code,
    (nextCode) => {
        const nextCountry = props.countries.find(
            (country) => country.code === nextCode,
        );

        form.headquarters_country = nextCode;

        if (nextCountry) {
            form.timezone = nextCountry.default_timezone;
        }

        if (nextCode !== 'HU') {
            form.group_tax_number = '';
            form.statistical_code = '';
            form.headquarters_street_type = '';

            if (form.vat_status === 'kata') {
                form.vat_status = 'general';
            }
        }

        if (!requiresState.value) {
            form.headquarters_state = '';
        }

        lookupStatus.value = null;
        lookupHttp.clearErrors();
    },
);

watch(locale, (nextLocale) => {
    form.locale = nextLocale;
});

const applyTaxpayerData = (taxpayer: TaxpayerPayload): void => {
    form.tax_number = taxpayer.tax_number;
    form.legal_name = taxpayer.legal_name;

    if (taxpayer.short_name) {
        form.short_name = taxpayer.short_name;
    }
    if (
        taxpayer.company_type &&
        props.companyTypes.includes(taxpayer.company_type)
    ) {
        form.company_type = taxpayer.company_type;
    }
    if (
        taxpayer.vat_status &&
        availableVatStatuses.value.includes(taxpayer.vat_status)
    ) {
        form.vat_status = taxpayer.vat_status;
    }
    if (taxpayer.group_tax_number) {
        form.group_tax_number = taxpayer.group_tax_number;
    }
    if (taxpayer.headquarters_country) {
        form.headquarters_country = taxpayer.headquarters_country;
    }
    if (taxpayer.headquarters_postal_code) {
        form.headquarters_postal_code = taxpayer.headquarters_postal_code;
    }
    if (taxpayer.headquarters_city) {
        form.headquarters_city = taxpayer.headquarters_city;
    }
    if (taxpayer.headquarters_street_name) {
        form.headquarters_street_name = taxpayer.headquarters_street_name;
    }
    if (taxpayer.headquarters_street_type) {
        form.headquarters_street_type = taxpayer.headquarters_street_type;
    }
    if (taxpayer.headquarters_house_number) {
        form.headquarters_house_number = taxpayer.headquarters_house_number;
    }
};

const extractLookupErrorMessage = (error: unknown): string => {
    if (typeof error === 'object' && error !== null) {
        const candidate = error as {
            response?: {
                data?: {
                    message?: string;
                };
            };
        };

        if (typeof candidate.response?.data?.message === 'string') {
            return candidate.response.data.message;
        }
    }

    return t('core::registration.nav_lookup.error');
};

const lookupTaxpayer = async (): Promise<void> => {
    lookupStatus.value = null;
    lookupHttp.clearErrors();
    lookupHttp.tax_number = form.tax_number;

    try {
        const payload = await lookupHttp.submit(taxpayerLookup());

        if (payload.status === 'found' && payload.taxpayer) {
            applyTaxpayerData(payload.taxpayer);
            lookupStatus.value = {
                variant: 'default',
                message:
                    payload.message ?? t('core::registration.nav_lookup.found'),
            };
        } else {
            lookupStatus.value = {
                variant: 'default',
                message:
                    payload.message ??
                    t('core::registration.nav_lookup.not_found'),
            };
        }
    } catch (error: unknown) {
        if (!lookupHttp.errors.tax_number) {
            lookupStatus.value = {
                variant: 'default',
                message: extractLookupErrorMessage(error),
            };
        }
    }
};

const planName = (plan: PlanOption): string =>
    locale.value === 'hu' ? plan.name_hu : plan.name_en;

const planDescription = (plan: PlanOption): string =>
    locale.value === 'hu' ? plan.description_hu : plan.description_en;

const planLimitLabels = (plan: PlanOption): string[] =>
    (['users', 'locations', 'products'] as const)
        .filter((key) => key in plan.limits)
        .map((key) =>
            t(`core::registration.plan.limit_${key}`, {
                count:
                    plan.limits[key] === null
                        ? t('core::registration.plan.unlimited')
                        : String(plan.limits[key]),
            }),
        );

const submit = (): void => {
    form.post(store.url(), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <div>
        <Head :title="t('auth.register.head')" />

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <Alert v-if="props.referral.active" data-test="referral-activated">
                <Gift />
                <AlertTitle>{{
                    t('core::registration.referral.activated')
                }}</AlertTitle>
                <AlertDescription>{{
                    t('core::registration.referral.description')
                }}</AlertDescription>
            </Alert>

            <Card data-test="register-plan-card">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <Layers class="size-4 text-muted-foreground" />
                        {{ t('core::registration.sections.plan') }}
                    </CardTitle>
                    <CardDescription>
                        {{ t('core::registration.sections.plan_description') }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <p
                        v-if="props.plans.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('core::registration.plan.empty') }}
                    </p>
                    <div
                        v-else
                        class="grid gap-3 sm:grid-cols-3"
                        role="radiogroup"
                    >
                        <label
                            v-for="plan in props.plans"
                            :key="plan.slug"
                            class="flex cursor-pointer flex-col gap-2 rounded-lg border p-4 text-sm has-[:checked]:border-primary has-[:checked]:ring-2 has-[:checked]:ring-primary/30"
                            :data-test="`register-plan-${plan.slug}`"
                        >
                            <span class="flex items-center gap-2 font-medium">
                                <input
                                    v-model="form.plan"
                                    type="radio"
                                    name="plan"
                                    :value="plan.slug"
                                    required
                                />
                                {{ planName(plan) }}
                            </span>
                            <span class="text-muted-foreground">{{
                                planDescription(plan)
                            }}</span>
                            <ul class="grid gap-0.5 text-xs">
                                <li
                                    v-for="label in planLimitLabels(plan)"
                                    :key="label"
                                >
                                    {{ label }}
                                </li>
                            </ul>
                        </label>
                    </div>
                    <InputError :message="form.errors.plan" />
                    <p class="text-xs text-muted-foreground">
                        {{ t('core::registration.plan.note') }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <Building2 class="size-4 text-muted-foreground" />
                        {{ t('core::registration.sections.country') }}
                    </CardTitle>
                    <CardDescription>
                        {{
                            t('core::registration.sections.country_description')
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="country_code">{{
                            t('core::registration.fields.country_code')
                        }}</Label>
                        <select
                            id="country_code"
                            v-model="form.country_code"
                            name="country_code"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            data-test="register-country-select"
                        >
                            <option
                                v-for="country in sortedCountries"
                                :key="country.code"
                                :value="country.code"
                            >
                                {{ countryLabel(country) }}
                            </option>
                        </select>
                        <InputError :message="form.errors.country_code" />
                    </div>

                    <div
                        v-if="selectedCountry"
                        class="flex flex-wrap gap-2"
                        data-test="country-defaults"
                    >
                        <Badge variant="secondary">
                            {{
                                t('core::registration.fields.currency_badge', {
                                    currency: selectedCountry.default_currency,
                                })
                            }}
                        </Badge>
                        <Badge variant="outline">
                            {{
                                t('core::registration.fields.timezone_badge', {
                                    timezone: selectedCountry.default_timezone,
                                })
                            }}
                        </Badge>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{
                        t('core::registration.sections.company')
                    }}</CardTitle>
                    <CardDescription>{{
                        t('core::registration.sections.company_description')
                    }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div v-if="isHungary" class="grid gap-2">
                        <Label for="tax_number">{{
                            t('core::registration.fields.tax_number')
                        }}</Label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <Input
                                id="tax_number"
                                v-model="form.tax_number"
                                type="text"
                                name="tax_number"
                                required
                                :placeholder="taxPlaceholder"
                                data-test="register-tax-number"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="
                                    lookupHttp.processing ||
                                    !form.tax_number.trim()
                                "
                                data-test="nav-lookup-button"
                                @click="lookupTaxpayer"
                            >
                                <Spinner v-if="lookupHttp.processing" />
                                <Search v-else class="size-4" />
                                {{ t('core::registration.nav_lookup.button') }}
                            </Button>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ t('core::registration.nav_lookup.hint') }}
                        </p>
                        <InputError
                            :message="
                                form.errors.tax_number ??
                                lookupHttp.errors.tax_number
                            "
                        />
                        <Alert
                            v-if="lookupStatus"
                            :variant="lookupStatus.variant"
                            role="status"
                            data-test="nav-lookup-status"
                        >
                            <AlertDescription>{{
                                lookupStatus.message
                            }}</AlertDescription>
                        </Alert>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="company_type">{{
                                t('core::registration.fields.company_type')
                            }}</Label>
                            <select
                                id="company_type"
                                v-model="form.company_type"
                                name="company_type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            >
                                <option
                                    v-for="type in companyTypes"
                                    :key="type"
                                    :value="type"
                                >
                                    {{
                                        t(
                                            `core::registration.company_types.${type}`,
                                        )
                                    }}
                                </option>
                            </select>
                            <InputError :message="form.errors.company_type" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="vat_status">{{
                                t('core::registration.fields.vat_status')
                            }}</Label>
                            <select
                                id="vat_status"
                                v-model="form.vat_status"
                                name="vat_status"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                data-test="register-vat-status"
                            >
                                <option
                                    v-for="status in availableVatStatuses"
                                    :key="status"
                                    :value="status"
                                >
                                    {{
                                        t(
                                            `core::registration.vat_statuses.${status}`,
                                        )
                                    }}
                                </option>
                            </select>
                            <InputError :message="form.errors.vat_status" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="legal_name">{{
                                t('core::registration.fields.legal_name')
                            }}</Label>
                            <Input
                                id="legal_name"
                                v-model="form.legal_name"
                                type="text"
                                name="legal_name"
                                required
                                data-test="register-legal-name"
                            />
                            <InputError :message="form.errors.legal_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="short_name">{{
                                t('core::registration.fields.short_name')
                            }}</Label>
                            <Input
                                id="short_name"
                                v-model="form.short_name"
                                type="text"
                                name="short_name"
                            />
                            <InputError :message="form.errors.short_name" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div v-if="!isHungary" class="grid gap-2">
                            <Label for="tax_number_local">{{
                                t(
                                    'core::registration.fields.tax_number_optional',
                                )
                            }}</Label>
                            <Input
                                id="tax_number_local"
                                v-model="form.tax_number"
                                type="text"
                                name="tax_number"
                                :placeholder="taxPlaceholder"
                                data-test="register-tax-number"
                            />
                            <InputError :message="form.errors.tax_number" />
                        </div>

                        <div v-if="isHungary" class="grid gap-2">
                            <Label for="group_tax_number">{{
                                t('core::registration.fields.group_tax_number')
                            }}</Label>
                            <Input
                                id="group_tax_number"
                                v-model="form.group_tax_number"
                                type="text"
                                name="group_tax_number"
                                placeholder="12345678-5-41"
                                data-test="register-group-tax-number"
                            />
                            <InputError
                                :message="form.errors.group_tax_number"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="eu_vat_number">{{
                                t('core::registration.fields.eu_vat_number')
                            }}</Label>
                            <Input
                                id="eu_vat_number"
                                v-model="form.eu_vat_number"
                                type="text"
                                name="eu_vat_number"
                                :placeholder="euVatPlaceholder"
                            />
                            <InputError :message="form.errors.eu_vat_number" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="registration_number">{{
                                t(
                                    'core::registration.fields.registration_number',
                                )
                            }}</Label>
                            <Input
                                id="registration_number"
                                v-model="form.registration_number"
                                type="text"
                                name="registration_number"
                            />
                            <InputError
                                :message="form.errors.registration_number"
                            />
                        </div>

                        <div v-if="isHungary" class="grid gap-2">
                            <Label for="statistical_code">{{
                                t('core::registration.fields.statistical_code')
                            }}</Label>
                            <Input
                                id="statistical_code"
                                v-model="form.statistical_code"
                                type="text"
                                name="statistical_code"
                                placeholder="12345678-4791-113-01"
                                data-test="register-statistical-code"
                            />
                            <InputError
                                :message="form.errors.statistical_code"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{
                        t('core::registration.sections.address')
                    }}</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="headquarters_postal_code">{{
                                t(
                                    'core::registration.fields.headquarters_postal_code',
                                )
                            }}</Label>
                            <Input
                                id="headquarters_postal_code"
                                v-model="form.headquarters_postal_code"
                                type="text"
                                name="headquarters_postal_code"
                                required
                                data-test="register-postal-code"
                            />
                            <InputError
                                :message="form.errors.headquarters_postal_code"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="headquarters_city">{{
                                t('core::registration.fields.headquarters_city')
                            }}</Label>
                            <Input
                                id="headquarters_city"
                                v-model="form.headquarters_city"
                                type="text"
                                name="headquarters_city"
                                required
                                data-test="register-city"
                            />
                            <PostalCityChoices
                                :candidates="cityCandidates"
                                @choose="chooseCity"
                            />
                            <InputError
                                :message="form.errors.headquarters_city"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div
                            class="grid gap-2"
                            :class="
                                isHungary ? 'sm:col-span-1' : 'sm:col-span-2'
                            "
                        >
                            <Label for="headquarters_street_name">{{
                                t(
                                    'core::registration.fields.headquarters_street_name',
                                )
                            }}</Label>
                            <Input
                                id="headquarters_street_name"
                                v-model="form.headquarters_street_name"
                                type="text"
                                name="headquarters_street_name"
                                required
                                data-test="register-street-name"
                            />
                            <InputError
                                :message="form.errors.headquarters_street_name"
                            />
                        </div>

                        <div v-if="isHungary" class="grid gap-2">
                            <Label for="headquarters_street_type">{{
                                t(
                                    'core::registration.fields.headquarters_street_type',
                                )
                            }}</Label>
                            <Input
                                id="headquarters_street_type"
                                v-model="form.headquarters_street_type"
                                type="text"
                                name="headquarters_street_type"
                                required
                                data-test="register-street-type"
                            />
                            <InputError
                                :message="form.errors.headquarters_street_type"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="headquarters_house_number">{{
                                t(
                                    'core::registration.fields.headquarters_house_number',
                                )
                            }}</Label>
                            <Input
                                id="headquarters_house_number"
                                v-model="form.headquarters_house_number"
                                type="text"
                                name="headquarters_house_number"
                                :required="isHungary"
                                data-test="register-house-number"
                            />
                            <InputError
                                :message="form.errors.headquarters_house_number"
                            />
                        </div>
                    </div>

                    <div v-if="requiresState" class="grid gap-2">
                        <Label for="headquarters_state">{{
                            t('core::registration.fields.headquarters_state')
                        }}</Label>
                        <Input
                            id="headquarters_state"
                            v-model="form.headquarters_state"
                            type="text"
                            name="headquarters_state"
                            required
                        />
                        <InputError :message="form.errors.headquarters_state" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="mailing_address">{{
                            t('core::registration.fields.mailing_address')
                        }}</Label>
                        <Input
                            id="mailing_address"
                            v-model="form.mailing_address"
                            type="text"
                            name="mailing_address"
                        />
                        <InputError :message="form.errors.mailing_address" />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{
                        t('core::registration.sections.bank')
                    }}</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="bank_name">{{
                                t('core::registration.fields.bank_name')
                            }}</Label>
                            <Input
                                id="bank_name"
                                v-model="form.bank_name"
                                type="text"
                                name="bank_name"
                            />
                            <InputError :message="form.errors.bank_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="bank_account">{{
                                t('core::registration.fields.bank_account')
                            }}</Label>
                            <Input
                                id="bank_account"
                                v-model="form.bank_account"
                                type="text"
                                name="bank_account"
                            />
                            <InputError :message="form.errors.bank_account" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="iban">{{
                                t('core::registration.fields.iban')
                            }}</Label>
                            <Input
                                id="iban"
                                v-model="form.iban"
                                type="text"
                                name="iban"
                            />
                            <InputError :message="form.errors.iban" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="swift">{{
                                t('core::registration.fields.swift')
                            }}</Label>
                            <Input
                                id="swift"
                                v-model="form.swift"
                                type="text"
                                name="swift"
                            />
                            <InputError :message="form.errors.swift" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="default_payment_method">{{
                                t(
                                    'core::registration.fields.default_payment_method',
                                )
                            }}</Label>
                            <select
                                id="default_payment_method"
                                v-model="form.default_payment_method"
                                name="default_payment_method"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            >
                                <option
                                    v-for="method in paymentMethods"
                                    :key="method"
                                    :value="method"
                                >
                                    {{
                                        t(
                                            `core::registration.payment_methods.${method}`,
                                        )
                                    }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.default_payment_method"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="default_payment_terms_days">{{
                                t(
                                    'core::registration.fields.default_payment_terms_days',
                                )
                            }}</Label>
                            <Input
                                id="default_payment_terms_days"
                                v-model="form.default_payment_terms_days"
                                type="number"
                                min="0"
                                max="365"
                                name="default_payment_terms_days"
                            />
                            <InputError
                                :message="
                                    form.errors.default_payment_terms_days
                                "
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{
                        t('core::registration.sections.account')
                    }}</CardTitle>
                    <CardDescription>{{
                        t('core::registration.fields.contact_fallback_hint')
                    }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="name">{{
                                t('auth.register.name')
                            }}</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                type="text"
                                required
                                autocomplete="name"
                                name="name"
                                :placeholder="
                                    t('auth.register.name_placeholder')
                                "
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="email">{{
                                t('auth.register.email')
                            }}</Label>
                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autocomplete="email"
                                name="email"
                                placeholder="email@example.com"
                            />
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="phone">{{
                                t('core::registration.fields.phone')
                            }}</Label>
                            <Input
                                id="phone"
                                v-model="form.phone"
                                type="tel"
                                autocomplete="tel"
                                name="phone"
                            />
                            <InputError :message="form.errors.phone" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="password">{{
                                t('auth.register.password')
                            }}</Label>
                            <PasswordInput
                                id="password"
                                v-model="form.password"
                                required
                                autocomplete="new-password"
                                name="password"
                                :placeholder="t('auth.register.password')"
                                :passwordrules="passwordRules"
                            />
                            <InputError :message="form.errors.password" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="password_confirmation">{{
                                t('auth.register.confirm_password')
                            }}</Label>
                            <PasswordInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                required
                                autocomplete="new-password"
                                name="password_confirmation"
                                :placeholder="
                                    t('auth.register.confirm_password')
                                "
                                :passwordrules="passwordRules"
                            />
                            <InputError
                                :message="form.errors.password_confirmation"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="contact_name">{{
                                t('core::registration.fields.contact_name')
                            }}</Label>
                            <Input
                                id="contact_name"
                                v-model="form.contact_name"
                                type="text"
                                name="contact_name"
                            />
                            <InputError :message="form.errors.contact_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="contact_email">{{
                                t('core::registration.fields.contact_email')
                            }}</Label>
                            <Input
                                id="contact_email"
                                v-model="form.contact_email"
                                type="email"
                                name="contact_email"
                            />
                            <InputError :message="form.errors.contact_email" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="contact_phone">{{
                                t('core::registration.fields.contact_phone')
                            }}</Label>
                            <Input
                                id="contact_phone"
                                v-model="form.contact_phone"
                                type="tel"
                                name="contact_phone"
                            />
                            <InputError :message="form.errors.contact_phone" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="invoice_notification_email">{{
                                t(
                                    'core::registration.fields.invoice_notification_email',
                                )
                            }}</Label>
                            <Input
                                id="invoice_notification_email"
                                v-model="form.invoice_notification_email"
                                type="email"
                                name="invoice_notification_email"
                            />
                            <InputError
                                :message="
                                    form.errors.invoice_notification_email
                                "
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{
                        t('core::registration.sections.legal')
                    }}</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-3">
                    <div class="grid gap-1.5">
                        <Label
                            for="terms_accepted"
                            class="flex items-start gap-3 leading-snug"
                        >
                            <Checkbox
                                id="terms_accepted"
                                :model-value="form.terms_accepted"
                                data-test="register-terms-accepted"
                                @update:model-value="
                                    (value) =>
                                        (form.terms_accepted = value === true)
                                "
                            />
                            <span>{{
                                t('core::registration.fields.terms_accepted', {
                                    version: legalVersions.terms,
                                    dpaVersion: legalVersions.dpa,
                                })
                            }}</span>
                        </Label>
                        <p class="ps-7 text-xs text-muted-foreground">
                            {{ t('core::registration.documents.open_hint') }}
                            <a
                                :href="terms().url"
                                target="_blank"
                                rel="noopener"
                                class="underline underline-offset-4"
                                data-test="register-terms-link"
                                >{{
                                    t('core::registration.documents.terms')
                                }}</a
                            >,
                            <a
                                :href="dpa().url"
                                target="_blank"
                                rel="noopener"
                                class="underline underline-offset-4"
                                data-test="register-dpa-link"
                                >{{ t('core::registration.documents.dpa') }}</a
                            >
                        </p>
                        <InputError :message="form.errors.terms_accepted" />
                    </div>

                    <div class="grid gap-1.5">
                        <Label
                            for="privacy_accepted"
                            class="flex items-start gap-3 leading-snug"
                        >
                            <Checkbox
                                id="privacy_accepted"
                                :model-value="form.privacy_accepted"
                                data-test="register-privacy-accepted"
                                @update:model-value="
                                    (value) =>
                                        (form.privacy_accepted = value === true)
                                "
                            />
                            <span>{{
                                t(
                                    'core::registration.fields.privacy_accepted',
                                    {
                                        version: legalVersions.privacy,
                                    },
                                )
                            }}</span>
                        </Label>
                        <p class="ps-7 text-xs text-muted-foreground">
                            <a
                                :href="privacy().url"
                                target="_blank"
                                rel="noopener"
                                class="underline underline-offset-4"
                                data-test="register-privacy-link"
                                >{{
                                    t('core::registration.documents.privacy')
                                }}</a
                            >
                        </p>
                        <InputError :message="form.errors.privacy_accepted" />
                    </div>

                    <div class="grid gap-1.5">
                        <Label
                            for="newsletter_consent"
                            class="flex items-start gap-3 leading-snug"
                        >
                            <Checkbox
                                id="newsletter_consent"
                                :model-value="form.newsletter_consent"
                                data-test="register-newsletter-consent"
                                @update:model-value="
                                    (value) =>
                                        (form.newsletter_consent =
                                            value === true)
                                "
                            />
                            <span>{{
                                t(
                                    'core::registration.fields.newsletter_consent',
                                )
                            }}</span>
                        </Label>
                        <InputError :message="form.errors.newsletter_consent" />
                    </div>
                </CardContent>
            </Card>

            <Button
                type="submit"
                class="w-full"
                :disabled="form.processing"
                data-test="register-user-button"
            >
                <Spinner v-if="form.processing" />
                {{ t('auth.register.submit') }}
            </Button>

            <div class="text-center text-sm text-muted-foreground">
                {{ t('auth.register.has_account') }}
                <TextLink :href="login()" class="underline underline-offset-4">
                    {{ t('auth.login.head') }}
                </TextLink>
            </div>
        </form>
    </div>
</template>
