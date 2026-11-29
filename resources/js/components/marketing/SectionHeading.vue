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
            class="inline-flex items-center gap-2 rounded-full bg-brand-card px-3 py-1.5 text-sm font-medium text-brand-ink-muted"
        >
            <span
                class="size-2 rounded-full bg-brand-accent"
                aria-hidden="true"
            />
            {{ t(eyebrow) }}
        </p>
        <h2
            :id="id"
            class="mt-4 text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
        >
            {{ t(title) }}
        </h2>
        <p class="mt-4 text-lg text-pretty text-brand-ink-muted">
            {{ t(subtitle) }}
        </p>
    </div>
</template>
