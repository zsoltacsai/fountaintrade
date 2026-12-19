<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { apply } from '@/routes/core/onboarding';
import type { OnboardingStep } from '@/types';

type Mode = {
    value: string;
    url: string | null;
};

const props = defineProps<{
    step: OnboardingStep;
    isLast: boolean;
}>();

const emit = defineEmits<{
    saved: [];
}>();

const { t } = useI18n();

const modes = computed(() => {
    const modes = props.step.options.modes;

    return Array.isArray(modes) ? (modes as Mode[]) : [];
});

const form = useForm({ mode: 'none' });

const submit = (): void => {
    const target = modes.value.find((mode) => mode.value === form.mode)?.url;

    form.post(apply.url({ step: props.step.key }), {
        preserveScroll: true,
        onSuccess: () => {
            emit('saved');

            if (target) {
                router.visit(target);
            }
        },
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
                {{ t('invoicing::onboarding.mode.legend') }}
            </legend>
            <label
                v-for="mode in modes"
                :key="mode.value"
                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary-soft has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/40"
            >
                <input
                    v-model="form.mode"
                    type="radio"
                    name="mode"
                    :value="mode.value"
                    class="mt-1"
                    :data-test="`onboarding-mode-${mode.value}`"
                />
                <span class="grid gap-0.5">
                    <span class="text-sm font-medium">{{
                        t(
                            `invoicing::onboarding.mode.options.${mode.value}.label`,
                        )
                    }}</span>
                    <span class="text-sm text-muted-foreground">{{
                        t(
                            `invoicing::onboarding.mode.options.${mode.value}.help`,
                        )
                    }}</span>
                </span>
            </label>
            <InputError :message="form.errors.mode" />
        </fieldset>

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
