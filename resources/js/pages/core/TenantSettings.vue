<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { usePermissions } from '@/composables/usePermissions';
import {
    privacy as privacySettings,
    update as updateSettings,
} from '@/routes/core/tenant-settings';
import { show as dpaSettings } from '@/routes/core/tenant-settings/dpa';
import { index as privacyTemplates } from '@/routes/core/tenant-settings/privacy-templates';
import { update as updateProfile } from '@/routes/core/tenant-settings/profile';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

type TenantItem = {
    id: number;
    name: string;
    slug: string;
    country_code: string;
    currency_code: string;
    locale: string | null;
    default_country: string | null;
    effective_default_country: string;
};

type CountryItem = {
    value: string;
    label: string;
};

type ProfileItem = {
    legal_name: string;
    short_name: string | null;
    contact_name: string;
    contact_email: string;
    contact_phone: string | null;
    invoice_notification_email: string;
    default_payment_method: string;
    default_payment_terms_days: number;
    timezone: string;
};

type LocaleItem = {
    code: string;
    name: string;
};

const props = defineProps<{
    tenant: TenantItem;
    profile: ProfileItem | null;
    locales: LocaleItem[];
    countries: CountryItem[];
    timezones: string[];
    paymentMethods: string[];
    canManage: boolean;
}>();

const { t } = useI18n();
const { can } = usePermissions();

const settingsForm = useForm({
    name: props.tenant.name,
    locale: props.tenant.locale ?? '',
    default_country: props.tenant.default_country ?? '',
});

const profileForm = useForm({
    short_name: props.profile?.short_name ?? '',
    contact_name: props.profile?.contact_name ?? '',
    contact_email: props.profile?.contact_email ?? '',
    contact_phone: props.profile?.contact_phone ?? '',
    invoice_notification_email: props.profile?.invoice_notification_email ?? '',
    default_payment_method: props.profile?.default_payment_method ?? 'transfer',
    default_payment_terms_days: props.profile?.default_payment_terms_days ?? 8,
    timezone: props.profile?.timezone ?? 'Europe/Budapest',
});

const timezoneGroups = computed(() => {
    const groups: Record<string, string[]> = {};

    for (const identifier of props.timezones) {
        const region = identifier.includes('/')
            ? identifier.split('/')[0]
            : 'UTC';

        (groups[region] ??= []).push(identifier);
    }

    return Object.entries(groups);
});

const submitSettings = (): void => {
    settingsForm
        .transform((data) => ({
            ...data,
            locale: data.locale === '' ? null : data.locale,
            default_country:
                data.default_country === '' ? null : data.default_country,
        }))
        .patch(updateSettings.url(), { preserveScroll: true });
};

const submitProfile = (): void => {
    profileForm.patch(updateProfile.url(), { preserveScroll: true });
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm disabled:opacity-60';
</script>

<template>
    <Head :title="t('core::tenant-settings.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::tenant-settings.title')"
            :description="t('core::tenant-settings.description')"
        />

        <p
            v-if="!canManage"
            class="rounded-lg border border-dashed border-border bg-card p-4 text-sm text-muted-foreground"
            data-test="settings-read-only"
        >
            {{ t('core::tenant-settings.read_only') }}
        </p>

        <PageSection
            as="form"
            class="grid gap-4 sm:grid-cols-2"
            data-test="settings-form"
            @submit.prevent="submitSettings"
        >
            <div class="sm:col-span-2">
                <h3 class="font-medium">
                    {{ t('core::tenant-settings.general.title') }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ t('core::tenant-settings.general.description') }}
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="tenant-name">{{
                    t('core::tenant-settings.general.name')
                }}</Label>
                <Input
                    id="tenant-name"
                    v-model="settingsForm.name"
                    required
                    maxlength="255"
                    :disabled="!canManage"
                />
                <InputError :message="settingsForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="tenant-locale">{{
                    t('core::tenant-settings.general.locale')
                }}</Label>
                <select
                    id="tenant-locale"
                    v-model="settingsForm.locale"
                    :class="selectClass"
                    :disabled="!canManage"
                >
                    <option value="">
                        {{ t('core::tenant-settings.general.locale_inherit') }}
                    </option>
                    <option
                        v-for="locale in locales"
                        :key="locale.code"
                        :value="locale.code"
                    >
                        {{ locale.name }}
                    </option>
                </select>
                <InputError :message="settingsForm.errors.locale" />
            </div>

            <div class="grid gap-2">
                <Label for="tenant-country">{{
                    t('core::tenant-settings.general.country')
                }}</Label>
                <Input
                    id="tenant-country"
                    :model-value="tenant.country_code"
                    disabled
                />
            </div>

            <div class="grid gap-2">
                <Label for="tenant-currency">{{
                    t('core::tenant-settings.general.currency')
                }}</Label>
                <Input
                    id="tenant-currency"
                    :model-value="tenant.currency_code"
                    disabled
                />
            </div>

            <p class="text-xs text-muted-foreground sm:col-span-2">
                {{ t('core::tenant-settings.general.country_help') }}
            </p>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="tenant-default-country">{{
                    t('core::tenant-settings.general.default_country')
                }}</Label>
                <select
                    id="tenant-default-country"
                    v-model="settingsForm.default_country"
                    :class="selectClass"
                    :disabled="!canManage"
                    data-test="default-country"
                >
                    <option value="">
                        {{
                            t(
                                'core::tenant-settings.general.default_country_inherit',
                            )
                        }}
                    </option>
                    <option
                        v-for="country in countries"
                        :key="country.value"
                        :value="country.value"
                    >
                        {{ country.label }}
                    </option>
                </select>
                <p class="text-xs text-muted-foreground">
                    {{
                        t('core::tenant-settings.general.default_country_help')
                    }}
                </p>
                <InputError :message="settingsForm.errors.default_country" />
            </div>

            <div v-if="canManage" class="flex justify-end sm:col-span-2">
                <Button
                    type="submit"
                    :disabled="settingsForm.processing"
                    data-test="settings-submit"
                >
                    <Spinner v-if="settingsForm.processing" />
                    {{ t('core::tenant-settings.general.save') }}
                </Button>
            </div>
        </PageSection>

        <div
            v-if="profile === null"
            class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border bg-card p-8 text-center"
            data-test="profile-missing"
        >
            <p class="font-medium">
                {{ t('core::tenant-settings.profile.missing.title') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('core::tenant-settings.profile.missing.description') }}
            </p>
        </div>

        <PageSection
            as="form"
            v-else
            class="grid gap-4 sm:grid-cols-2"
            data-test="profile-form"
            @submit.prevent="submitProfile"
        >
            <div class="sm:col-span-2">
                <h3 class="font-medium">
                    {{ t('core::tenant-settings.profile.title') }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ t('core::tenant-settings.profile.description') }}
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="profile-legal-name">{{
                    t('core::tenant-settings.profile.legal_name')
                }}</Label>
                <Input
                    id="profile-legal-name"
                    :model-value="profile.legal_name"
                    disabled
                />
            </div>

            <div class="grid gap-2">
                <Label for="profile-short-name">{{
                    t('core::tenant-settings.profile.short_name')
                }}</Label>
                <Input
                    id="profile-short-name"
                    v-model="profileForm.short_name"
                    maxlength="120"
                    :disabled="!canManage"
                />
                <InputError :message="profileForm.errors.short_name" />
            </div>

            <p class="text-xs text-muted-foreground sm:col-span-2">
                {{ t('core::tenant-settings.profile.legal_name_help') }}
            </p>

            <div class="grid gap-2">
                <Label for="profile-contact-name">{{
                    t('core::tenant-settings.profile.contact_name')
                }}</Label>
                <Input
                    id="profile-contact-name"
                    v-model="profileForm.contact_name"
                    required
                    maxlength="255"
                    :disabled="!canManage"
                />
                <InputError :message="profileForm.errors.contact_name" />
            </div>

            <div class="grid gap-2">
                <Label for="profile-contact-email">{{
                    t('core::tenant-settings.profile.contact_email')
                }}</Label>
                <Input
                    id="profile-contact-email"
                    v-model="profileForm.contact_email"
                    type="email"
                    required
                    maxlength="255"
                    :disabled="!canManage"
                />
                <InputError :message="profileForm.errors.contact_email" />
            </div>

            <div class="grid gap-2">
                <Label for="profile-contact-phone">{{
                    t('core::tenant-settings.profile.contact_phone')
                }}</Label>
                <Input
                    id="profile-contact-phone"
                    v-model="profileForm.contact_phone"
                    type="tel"
                    maxlength="32"
                    :disabled="!canManage"
                />
                <InputError :message="profileForm.errors.contact_phone" />
            </div>

            <div class="grid gap-2">
                <Label for="profile-invoice-email">{{
                    t(
                        'core::tenant-settings.profile.invoice_notification_email',
                    )
                }}</Label>
                <Input
                    id="profile-invoice-email"
                    v-model="profileForm.invoice_notification_email"
                    type="email"
                    required
                    maxlength="255"
                    :disabled="!canManage"
                />
                <InputError
                    :message="profileForm.errors.invoice_notification_email"
                />
            </div>

            <div class="grid gap-2">
                <Label for="profile-payment-method">{{
                    t('core::tenant-settings.profile.payment_method')
                }}</Label>
                <select
                    id="profile-payment-method"
                    v-model="profileForm.default_payment_method"
                    :class="selectClass"
                    :disabled="!canManage"
                >
                    <option
                        v-for="method in paymentMethods"
                        :key="method"
                        :value="method"
                    >
                        {{
                            t(`core::tenant-settings.payment_methods.${method}`)
                        }}
                    </option>
                </select>
                <InputError
                    :message="profileForm.errors.default_payment_method"
                />
            </div>

            <div class="grid gap-2">
                <Label for="profile-payment-terms">{{
                    t('core::tenant-settings.profile.payment_terms')
                }}</Label>
                <Input
                    id="profile-payment-terms"
                    v-model.number="profileForm.default_payment_terms_days"
                    type="number"
                    min="0"
                    max="365"
                    required
                    :disabled="!canManage"
                />
                <InputError
                    :message="profileForm.errors.default_payment_terms_days"
                />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="profile-timezone">{{
                    t('core::tenant-settings.profile.timezone')
                }}</Label>
                <select
                    id="profile-timezone"
                    v-model="profileForm.timezone"
                    :class="selectClass"
                    :disabled="!canManage"
                    data-test="profile-timezone"
                >
                    <optgroup
                        v-for="[region, identifiers] in timezoneGroups"
                        :key="region"
                        :label="region"
                    >
                        <option
                            v-for="identifier in identifiers"
                            :key="identifier"
                            :value="identifier"
                        >
                            {{ identifier }}
                        </option>
                    </optgroup>
                </select>
                <p class="text-xs text-muted-foreground">
                    {{ t('core::tenant-settings.profile.timezone_help') }}
                </p>
                <InputError :message="profileForm.errors.timezone" />
            </div>

            <div v-if="canManage" class="flex justify-end sm:col-span-2">
                <Button
                    type="submit"
                    :disabled="profileForm.processing"
                    data-test="profile-submit"
                >
                    <Spinner v-if="profileForm.processing" />
                    {{ t('core::tenant-settings.profile.save') }}
                </Button>
            </div>
        </PageSection>

        <ActionLinkBar>
            <ActionLink
                :href="privacySettings.url()"
                data-test="privacy-regime-link"
            >
                {{ t('core::privacy.title') }}
            </ActionLink>
            <ActionLink :href="dpaSettings.url()" data-test="dpa-link">
                {{ t('core::dpa.title') }}
            </ActionLink>
            <ActionLink
                v-if="can('core.privacy.manage')"
                :href="privacyTemplates.url()"
                data-test="privacy-templates-link"
            >
                {{ t('core::templates.title') }}
            </ActionLink>
        </ActionLinkBar>
    </PageContainer>
</template>
