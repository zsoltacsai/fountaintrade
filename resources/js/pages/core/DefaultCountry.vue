<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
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
</script>

<template>
    <Head :title="t('core::default-country.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::default-country.title')"
            :description="t('core::default-country.description')"
        />

        <p
            v-if="!canManage"
            class="rounded-lg border border-dashed border-border bg-card p-4 text-sm text-muted-foreground"
            data-test="default-country-read-only"
        >
            {{ t('core::default-country.read_only') }}
        </p>

        <PageSection
            as="form"
            data-test="default-country-form"
            @submit.prevent="submit"
        >
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::tenant-settings.general.default_country')"
                :hint="
                    t('core::tenant-settings.general.default_country_help') +
                    ' ' +
                    t('core::default-country.company_country', {
                        country: setting.company_country,
                    })
                "
                :error="form.errors.default_country"
            >
                <NativeSelect
                    :id="id"
                    v-model="form.default_country"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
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
                </NativeSelect>
            </FormField>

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
        </PageSection>
    </PageContainer>
</template>
