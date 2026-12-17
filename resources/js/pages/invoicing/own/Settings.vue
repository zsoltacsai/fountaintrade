<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type Profile = {
    country_code: string;
    version: string;
    assurance: string;
    performs: string[];
    does_not_perform: string[];
    notices: string[];
    readiness: { code: string; message: string }[];
} | null;

const props = defineProps<{
    active: boolean;
    activated_at: string | null;
    issuance_enabled: boolean;
    declarations_version: string;
    declarations_approved: boolean;
    numbering_confirmed: boolean;
    series: {
        id: number;
        prefix: string;
        pattern: string;
        sequence_width: number;
        year: number | null;
        next_sequence: number;
        last_issued_date: string | null;
        open: boolean;
    }[];
    declarations: string[];
    profile: Profile;
    branding: {
        footer_text: string | null;
        default_appearance: string;
        has_logo: boolean;
    };
}>();

const { t } = useI18n();
const activateForm = useForm({
    password: '',
    declarations: [] as string[],
});
const deactivateForm = useForm({ password: '' });
const brandingForm = useForm({
    footer_text: props.branding.footer_text ?? '',
    default_appearance: props.branding.default_appearance,
});
const logoVersion = ref(0);
const logoError = ref<string | null>(null);

const saveBranding = (): void => {
    brandingForm
        .transform((data) => ({
            ...data,
            footer_text: data.footer_text === '' ? null : data.footer_text,
        }))
        .put('/app/invoicing/own/branding', { preserveScroll: true });
};

const uploadLogo = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    logoError.value = null;
    router.post(
        '/app/invoicing/own/branding/logo',
        { logo: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                logoVersion.value += 1;
            },
            onError: (errors) => {
                logoError.value = errors.logo ?? null;
            },
            onFinish: () => {
                input.value = '';
            },
        },
    );
};

const removeLogo = (): void => {
    router.delete('/app/invoicing/own/branding/logo', {
        preserveScroll: true,
    });
};
const seriesForm = useForm({
    prefix: '',
    pattern: '{prefix}-{year}-{sequence}',
    year: new Date().getFullYear(),
    sequence_width: 6,
});

const openSeries = (): void => {
    seriesForm
        .transform((data) => ({
            ...data,
            year: data.pattern.includes('{year}') ? data.year : null,
        }))
        .post('/app/invoicing/own/series', {
            preserveScroll: true,
            onSuccess: () => seriesForm.reset('prefix'),
        });
};

const closeSeries = (id: number): void => {
    router.post(
        `/app/invoicing/own/series/${id}/close`,
        {},
        { preserveScroll: true },
    );
};

const toggleDeclaration = (key: string, checked: boolean): void => {
    activateForm.declarations = checked
        ? [...activateForm.declarations, key]
        : activateForm.declarations.filter((item) => item !== key);
};

const activate = (): void => {
    activateForm.post('/app/invoicing/own/activate', {
        preserveScroll: true,
        onFinish: () => activateForm.reset('password'),
    });
};

const deactivate = (): void => {
    deactivateForm.post('/app/invoicing/own/deactivate', {
        preserveScroll: true,
        onFinish: () => deactivateForm.reset('password'),
    });
};
</script>

<template>
    <Head :title="t('invoicing-own::own.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('invoicing-own::own.title')"
            :description="t('invoicing-own::own.description')"
        />

        <p class="text-sm font-medium">
            {{
                t(
                    props.active
                        ? 'invoicing-own::own.status.active'
                        : 'invoicing-own::own.status.inactive',
                )
            }}
        </p>
        <p
            v-if="!props.issuance_enabled"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.issuance_off') }}
        </p>
        <p
            v-if="!props.declarations_approved"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.declarations_unapproved') }}
        </p>
        <p
            v-if="props.profile === null"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.no_profile') }}
        </p>

        <PageSection v-if="props.profile !== null" class="grid gap-3">
            <h2 class="text-section-title">
                {{ t('invoicing-own::own.profile.heading') }}:
                {{ props.profile.country_code }} {{ props.profile.version }}
            </h2>
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.performs') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li v-for="item in props.profile.performs" :key="item">
                        {{ item }}
                    </li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.does_not_perform') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li
                        v-for="item in props.profile.does_not_perform"
                        :key="item"
                    >
                        {{ item }}
                    </li>
                </ul>
            </div>
            <div v-if="props.profile.notices.length > 0">
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.notices') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li v-for="item in props.profile.notices" :key="item">
                        {{ item }}
                    </li>
                </ul>
            </div>
            <div v-if="props.profile.readiness.length > 0">
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.readiness') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li
                        v-for="issue in props.profile.readiness"
                        :key="issue.code"
                    >
                        {{ issue.message }}
                    </li>
                </ul>
            </div>
        </PageSection>

        <PageSection
            as="form"
            v-if="
                !props.active &&
                props.profile !== null &&
                props.declarations_approved
            "
            class="grid gap-4"
            @submit.prevent="activate"
        >
            <h2 class="text-section-title">
                {{ t('invoicing-own::own.declarations.heading') }}
            </h2>
            <p class="text-xs text-muted-foreground">
                {{
                    t('invoicing-own::own.declarations.version', {
                        version: props.declarations_version,
                    })
                }}
            </p>
            <label
                v-for="key in props.declarations"
                :key="key"
                class="flex items-start gap-2 text-sm"
            >
                <input
                    type="checkbox"
                    class="mt-1"
                    :checked="activateForm.declarations.includes(key)"
                    @change="
                        toggleDeclaration(
                            key,
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <span>{{
                    t(`invoicing-own::own.declarations.items.${key}`)
                }}</span>
            </label>
            <InputError :message="activateForm.errors.declarations" />
            <div class="grid gap-2">
                <Label for="own-activate-password">
                    {{ t('invoicing-own::own.password') }}
                </Label>
                <Input
                    id="own-activate-password"
                    v-model="activateForm.password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
                <InputError :message="activateForm.errors.password" />
            </div>
            <div>
                <Button type="submit" :disabled="activateForm.processing">
                    {{ t('invoicing-own::own.activate') }}
                </Button>
            </div>
        </PageSection>

        <PageSection v-if="props.active" class="grid gap-3">
            <h2 class="text-section-title">
                {{ t('invoicing-own::own.series.heading') }}
            </h2>
            <p
                v-if="!props.numbering_confirmed"
                class="rounded-md border border-border p-3 text-sm"
            >
                {{ t('invoicing-own::own.series.unconfirmed') }}
            </p>
            <ul class="grid gap-1 text-sm">
                <li
                    v-for="item in props.series"
                    :key="item.id"
                    class="flex flex-wrap items-center gap-3"
                >
                    <span class="font-medium">{{ item.prefix }}</span>
                    <span>{{ item.pattern }}</span>
                    <span v-if="item.year !== null">{{ item.year }}</span>
                    <span>
                        {{
                            t('invoicing-own::own.series.next', {
                                next: item.next_sequence,
                            })
                        }}
                    </span>
                    <span v-if="!item.open">
                        {{ t('invoicing-own::own.series.closed_label') }}
                    </span>
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="closeSeries(item.id)"
                    >
                        {{ t('invoicing-own::own.series.close') }}
                    </Button>
                </li>
            </ul>
            <form
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="openSeries"
            >
                <div class="grid gap-2">
                    <Label for="own-series-prefix">
                        {{ t('invoicing-own::own.series.prefix') }}
                    </Label>
                    <Input
                        id="own-series-prefix"
                        v-model="seriesForm.prefix"
                        maxlength="16"
                        required
                    />
                    <InputError :message="seriesForm.errors.prefix" />
                </div>
                <div class="grid gap-2">
                    <Label for="own-series-pattern">
                        {{ t('invoicing-own::own.series.pattern') }}
                    </Label>
                    <Input
                        id="own-series-pattern"
                        v-model="seriesForm.pattern"
                        maxlength="64"
                    />
                    <InputError :message="seriesForm.errors.pattern" />
                </div>
                <div class="grid gap-2">
                    <Label for="own-series-year">
                        {{ t('invoicing-own::own.series.year') }}
                    </Label>
                    <Input
                        id="own-series-year"
                        v-model.number="seriesForm.year"
                        type="number"
                        min="2000"
                        max="2100"
                    />
                    <InputError :message="seriesForm.errors.year" />
                </div>
                <div class="grid gap-2">
                    <Label for="own-series-width">
                        {{ t('invoicing-own::own.series.sequence_width') }}
                    </Label>
                    <Input
                        id="own-series-width"
                        v-model.number="seriesForm.sequence_width"
                        type="number"
                        min="1"
                        max="9"
                    />
                    <InputError :message="seriesForm.errors.sequence_width" />
                </div>
                <div class="sm:col-span-2">
                    <Button type="submit" :disabled="seriesForm.processing">
                        {{ t('invoicing-own::own.series.open') }}
                    </Button>
                </div>
            </form>
        </PageSection>

        <PageSection v-if="props.active" class="grid gap-4">
            <h2 class="text-section-title">
                {{ t('invoicing-own::own.branding.heading') }}
            </h2>
            <form class="grid gap-3" @submit.prevent="saveBranding">
                <div class="grid gap-2">
                    <Label for="own-branding-footer">
                        {{ t('invoicing-own::own.branding.footer_text') }}
                    </Label>
                    <Input
                        id="own-branding-footer"
                        v-model="brandingForm.footer_text"
                        maxlength="500"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            t('invoicing-own::own.branding.footer_hint', {
                                max: 500,
                            })
                        }}
                    </p>
                    <InputError :message="brandingForm.errors.footer_text" />
                </div>
                <div class="grid gap-2">
                    <Label for="own-branding-appearance">
                        {{
                            t('invoicing-own::own.branding.default_appearance')
                        }}
                    </Label>
                    <NativeSelect
                        id="own-branding-appearance"
                        v-model="brandingForm.default_appearance"
                    >
                        <option value="electronic">
                            {{
                                t(
                                    'invoicing-own::own.branding.appearance.electronic',
                                )
                            }}
                        </option>
                        <option value="paper">
                            {{
                                t(
                                    'invoicing-own::own.branding.appearance.paper',
                                )
                            }}
                        </option>
                    </NativeSelect>
                    <InputError
                        :message="brandingForm.errors.default_appearance"
                    />
                </div>
                <div>
                    <Button type="submit" :disabled="brandingForm.processing">
                        {{ t('invoicing-own::own.branding.save') }}
                    </Button>
                </div>
            </form>
            <div class="grid gap-2">
                <Label for="own-branding-logo">
                    {{ t('invoicing-own::own.branding.logo') }}
                </Label>
                <img
                    v-if="props.branding.has_logo"
                    :src="`/app/invoicing/own/branding/logo?v=${logoVersion}`"
                    alt=""
                    class="max-h-16 w-auto self-start rounded border border-border"
                />
                <input
                    id="own-branding-logo"
                    type="file"
                    accept="image/png,image/jpeg"
                    class="text-sm"
                    @change="uploadLogo"
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('invoicing-own::own.branding.logo_hint') }}
                </p>
                <InputError :message="logoError ?? undefined" />
                <div v-if="props.branding.has_logo">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="removeLogo"
                    >
                        {{ t('invoicing-own::own.branding.logo_remove') }}
                    </Button>
                </div>
            </div>
        </PageSection>

        <PageSection
            as="form"
            v-if="props.active"
            class="grid gap-4"
            @submit.prevent="deactivate"
        >
            <div class="grid gap-2">
                <Label for="own-deactivate-password">
                    {{ t('invoicing-own::own.password') }}
                </Label>
                <Input
                    id="own-deactivate-password"
                    v-model="deactivateForm.password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
                <InputError :message="deactivateForm.errors.password" />
            </div>
            <div>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="deactivateForm.processing"
                >
                    {{ t('invoicing-own::own.deactivate') }}
                </Button>
            </div>
        </PageSection>
    </PageContainer>
</template>
