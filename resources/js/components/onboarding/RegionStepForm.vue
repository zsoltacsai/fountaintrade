<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import FormGrid from '@/components/FormGrid.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { apply } from '@/routes/core/onboarding';
import type { OnboardingStep } from '@/types';

type CountryItem = {
    value: string;
    label: string;
};

const props = defineProps<{
    step: OnboardingStep;
    isLast: boolean;
}>();

const emit = defineEmits<{
    saved: [];
}>();

const { t } = useI18n();

const countries = computed(
    () => (props.step.options.countries ?? []) as CountryItem[],
);
const countrySelectable = computed(
    () => props.step.options.default_country_available === true,
);
const timezones = computed(
    () => (props.step.options.timezones ?? []) as string[],
);

const currency = computed(() =>
    typeof props.step.current.currency === 'string'
        ? props.step.current.currency
        : null,
);

const timezoneGroups = computed(() => {
    const groups: Record<string, string[]> = {};

    for (const identifier of timezones.value) {
        const region = identifier.includes('/')
            ? identifier.split('/')[0]
            : 'UTC';

        (groups[region] ??= []).push(identifier);
    }

    return Object.entries(groups);
});

const form = useForm({
    timezone:
        typeof props.step.current.timezone === 'string'
            ? props.step.current.timezone
            : 'Europe/Budapest',
    default_country:
        typeof props.step.current.default_country === 'string'
            ? props.step.current.default_country
            : '',
});

const submit = (): void => {
    form.transform((data) => {
        const payload: Record<string, string | null> = {
            timezone: data.timezone,
        };

        if (countrySelectable.value) {
            payload.default_country =
                data.default_country === '' ? null : data.default_country;
        }

        return payload;
    }).post(apply.url({ step: props.step.key }), {
        preserveScroll: true,
        onSuccess: () => emit('saved'),
    });
};
</script>

<template>
    <form
        class="grid gap-4"
        :data-test="`onboarding-form-${step.key}`"
        @submit.prevent="submit"
    >
        <FormGrid>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.region.timezone')"
                :error="form.errors.timezone"
            >
                <NativeSelect
                    :id="id"
                    v-model="form.timezone"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    data-test="onboarding-timezone"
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
                </NativeSelect>
            </FormField>
            <FormField
                v-if="countrySelectable"
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.region.default_country')"
                :hint="
                    t('core::onboarding.page.region.company_country', {
                        country: String(step.current.company_country ?? ''),
                    })
                "
                :error="form.errors.default_country"
            >
                <NativeSelect
                    :id="id"
                    v-model="form.default_country"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    data-test="onboarding-default-country"
                >
                    <option value="">
                        {{
                            t(
                                'core::onboarding.page.region.default_country_inherit',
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
        </FormGrid>

        <p
            v-if="currency !== null"
            class="text-sm text-muted-foreground"
            data-test="onboarding-currency"
        >
            {{
                t('core::onboarding.page.region.currency', {
                    currency,
                })
            }}
        </p>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <slot name="skip" />
            <Button
                type="submit"
                :disabled="form.processing"
                data-test="onboarding-submit"
            >
                <Spinner v-if="form.processing" />
                {{
                    isLast
                        ? t('core::onboarding.page.save')
                        : t('core::onboarding.page.save_next')
                }}
            </Button>
        </div>
    </form>
</template>
