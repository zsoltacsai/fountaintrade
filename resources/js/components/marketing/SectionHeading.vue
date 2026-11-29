<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';

defineProps<{
    id: string;
    eyebrow: string;
    title: string;
    subtitle: string;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="max-w-2xl">
        <p
            class="text-sm font-semibold text-brand-accent dark:text-brand-foreground-muted"
        >
            {{ t(eyebrow) }}
        </p>
        <h2
            :id="id"
            class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl"
        >
            {{ t(title) }}
        </h2>
        <p class="mt-4 text-lg text-pretty text-brand-ink-muted">
            {{ t(subtitle) }}
        </p>
    </div>
</template>
