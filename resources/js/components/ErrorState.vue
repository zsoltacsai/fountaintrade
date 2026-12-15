<script setup lang="ts">
import { RefreshCw, TriangleAlert } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

defineEmits<{
    retry: [];
}>();

const { t } = useI18n();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-2 text-center"
        :class="compact ? 'px-4 py-6' : 'px-6 py-12'"
        role="alert"
        data-slot="error-state"
    >
        <div
            class="flex size-11 items-center justify-center rounded-full bg-danger-soft text-danger-soft-foreground"
        >
            <TriangleAlert class="size-5" aria-hidden="true" />
        </div>
        <p class="text-sm font-medium">{{ title ?? t('ui.error.title') }}</p>
        <p class="max-w-sm text-sm text-muted-foreground">
            {{ description ?? t('ui.error.description') }}
        </p>
        <Button
            variant="outline"
            size="sm"
            class="mt-2"
            @click="$emit('retry')"
        >
            <RefreshCw aria-hidden="true" />
            {{ t('ui.error.retry') }}
        </Button>
    </div>
</template>
