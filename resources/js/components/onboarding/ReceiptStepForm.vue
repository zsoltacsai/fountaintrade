<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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

const kinds = computed(() => {
    const kinds = props.step.options.document_kinds;

    return Array.isArray(kinds) ? (kinds as string[]) : [];
});

const form = useForm({
    document_kind:
        typeof props.step.current.document_kind === 'string'
            ? props.step.current.document_kind
            : 'slip',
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
        <fieldset class="grid gap-3">
            <legend class="mb-1 text-sm font-medium">
                {{ t('pos::onboarding.receipt.legend') }}
            </legend>
            <label
                v-for="kind in kinds"
                :key="kind"
                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary-soft has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/40"
            >
                <input
                    v-model="form.document_kind"
                    type="radio"
                    name="document_kind"
                    :value="kind"
                    class="mt-1"
                    :data-test="`onboarding-kind-${kind}`"
                />
                <span class="grid gap-0.5">
                    <span class="text-sm font-medium">{{
                        t(`pos::onboarding.receipt.kinds.${kind}.label`)
                    }}</span>
                    <span class="text-sm text-muted-foreground">{{
                        t(`pos::onboarding.receipt.kinds.${kind}.help`)
                    }}</span>
                </span>
            </label>
            <InputError :message="form.errors.document_kind" />
        </fieldset>

        <p class="text-sm text-muted-foreground">
            {{ t('pos::onboarding.receipt.note') }}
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
