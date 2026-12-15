<script setup lang="ts">
import { Inbox } from '@lucide/vue';
import type { Component } from 'vue';
import { useI18n } from '@/composables/useI18n';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        icon?: Component;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const { t } = useI18n();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-2 text-center"
        :class="compact ? 'px-4 py-6' : 'px-6 py-12'"
        data-slot="empty-state"
    >
        <div
            class="flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground"
        >
            <component :is="icon ?? Inbox" class="size-5" aria-hidden="true" />
        </div>
        <p class="text-sm font-medium">{{ title ?? t('ui.empty.title') }}</p>
        <p v-if="description" class="max-w-sm text-sm text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-2">
            <slot />
        </div>
    </div>
</template>
