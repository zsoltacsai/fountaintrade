<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';

type TwoFactorState = {
    enabled: boolean;
    required: boolean;
    setupUrl: string;
};

const page = usePage<{ twoFactor?: TwoFactorState | null }>();
const { t } = useI18n();

const state = computed(() => page.props.twoFactor ?? null);
const visible = computed(
    () =>
        state.value !== null &&
        !state.value.enabled &&
        !page.url.startsWith('/app/settings/security'),
);
</script>

<template>
    <div
        v-if="visible && state !== null"
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 border-b bg-sky-50 px-4 py-2 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100"
        data-test="two-factor-banner"
    >
        <span>{{
            state.required
                ? t('two_factor.banner.required')
                : t('two_factor.banner.message')
        }}</span>
        <Link :href="state.setupUrl" class="font-medium underline">
            {{ t('two_factor.banner.action') }}
        </Link>
    </div>
</template>
