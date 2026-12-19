<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import FormGrid from '@/components/FormGrid.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { apply } from '@/routes/core/onboarding';
import type { OnboardingStep } from '@/types';

const props = defineProps<{
    step: OnboardingStep;
    isLast: boolean;
}>();

const emit = defineEmits<{
    saved: [];
}>();

const { t } = useI18n();

const text = (key: string): string => {
    const value = props.step.current[key];

    return typeof value === 'string' ? value : '';
};

const form = useForm({
    code: text('code'),
    name: text('name'),
    address_line1: '',
    postal_code: '',
    city: '',
});

const submit = (): void => {
    form.post(apply.url({ step: props.step.key }), {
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
                :label="t('inventory::onboarding.location.code')"
                :error="form.errors.code"
                required
            >
                <Input
                    :id="id"
                    v-model="form.code"
                    maxlength="32"
                    required
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('inventory::onboarding.location.name')"
                :error="form.errors.name"
                required
            >
                <Input
                    :id="id"
                    v-model="form.name"
                    maxlength="120"
                    required
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('inventory::onboarding.location.address_line1')"
                :error="form.errors.address_line1"
            >
                <Input
                    :id="id"
                    v-model="form.address_line1"
                    maxlength="255"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('inventory::onboarding.location.postal_code')"
                :error="form.errors.postal_code"
            >
                <Input
                    :id="id"
                    v-model="form.postal_code"
                    maxlength="32"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('inventory::onboarding.location.city')"
                :error="form.errors.city"
            >
                <Input
                    :id="id"
                    v-model="form.city"
                    maxlength="120"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
        </FormGrid>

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
