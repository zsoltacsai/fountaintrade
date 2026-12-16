<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { update as updateDefaultCountry } from '@/routes/core/default-country';

type CountryItem = {
    value: string;
    label: string;
};

const props = defineProps<{
    setting: {
        default_country: string | null;
        effective_default_country: string;
        company_country: string;
    };
    countries: CountryItem[];
    canManage: boolean;
}>();

const { t } = useI18n();

const form = useForm({
    default_country: props.setting.default_country ?? '',
});

const submit = (): void => {
    form.transform((data) => ({
        default_country:
            data.default_country === '' ? null : data.default_country,
    })).patch(updateDefaultCountry.url(), { preserveScroll: true });
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm disabled:opacity-60';
</script>

<template>
    <Head :title="t('core::default-country.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-6">
        <Heading
            :title="t('core::default-country.title')"
            :description="t('core::default-country.description')"
        />

        <p
            v-if="!canManage"
            class="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground"
            data-test="default-country-read-only"
        >
            {{ t('core::default-country.read_only') }}
        </p>

        <form
            class="grid gap-4 rounded-lg border border-border p-4"
            data-test="default-country-form"
            @submit.prevent="submit"
        >
            <div class="grid gap-2">
                <Label for="default-country-select">{{
                    t('core::tenant-settings.general.default_country')
                }}</Label>
                <select
                    id="default-country-select"
                    v-model="form.default_country"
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
                <p class="text-xs text-muted-foreground">
                    {{
                        t('core::default-country.company_country', {
                            country: setting.company_country,
                        })
                    }}
                </p>
                <InputError :message="form.errors.default_country" />
            </div>

            <div v-if="canManage" class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="default-country-submit"
                >
                    <Spinner v-if="form.processing" />
                    {{ t('core::default-country.save') }}
                </Button>
            </div>
        </form>
    </div>
</template>
