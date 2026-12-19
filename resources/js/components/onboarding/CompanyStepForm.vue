<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import FormGrid from '@/components/FormGrid.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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

const paymentMethods = computed(() => {
    const methods = props.step.options.payment_methods;

    return Array.isArray(methods) ? (methods as string[]) : [];
});

const form = useForm({
    short_name: text('short_name'),
    contact_name: text('contact_name'),
    contact_email: text('contact_email'),
    contact_phone: text('contact_phone'),
    invoice_notification_email: text('invoice_notification_email'),
    default_payment_method: text('default_payment_method') || 'transfer',
    default_payment_terms_days:
        typeof props.step.current.default_payment_terms_days === 'number'
            ? props.step.current.default_payment_terms_days
            : 8,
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
                :label="t('core::onboarding.page.company.short_name')"
                :error="form.errors.short_name"
            >
                <Input
                    :id="id"
                    v-model="form.short_name"
                    maxlength="120"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.company.contact_name')"
                :error="form.errors.contact_name"
                required
            >
                <Input
                    :id="id"
                    v-model="form.contact_name"
                    maxlength="255"
                    :aria-describedby="describedBy"
                    aria-required="true"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.company.contact_email')"
                :error="form.errors.contact_email"
                required
            >
                <Input
                    :id="id"
                    v-model="form.contact_email"
                    type="email"
                    maxlength="255"
                    :aria-describedby="describedBy"
                    aria-required="true"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.company.contact_phone')"
                :error="form.errors.contact_phone"
            >
                <Input
                    :id="id"
                    v-model="form.contact_phone"
                    type="tel"
                    maxlength="32"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="
                    t(
                        'core::onboarding.page.company.invoice_notification_email',
                    )
                "
                :error="form.errors.invoice_notification_email"
                required
            >
                <Input
                    :id="id"
                    v-model="form.invoice_notification_email"
                    type="email"
                    maxlength="255"
                    :aria-describedby="describedBy"
                    aria-required="true"
                    :aria-invalid="invalid"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.company.payment_method')"
                :error="form.errors.default_payment_method"
            >
                <NativeSelect
                    :id="id"
                    v-model="form.default_payment_method"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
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
                </NativeSelect>
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('core::onboarding.page.company.payment_terms')"
                :error="form.errors.default_payment_terms_days"
                required
            >
                <Input
                    :id="id"
                    v-model.number="form.default_payment_terms_days"
                    type="number"
                    min="0"
                    max="365"
                    :aria-describedby="describedBy"
                    aria-required="true"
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
