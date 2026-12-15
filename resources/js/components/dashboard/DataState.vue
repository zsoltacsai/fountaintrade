<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import type { ResourceStatus } from '@/composables/useJsonResource';
import ErrorState from '@/components/ErrorState.vue';

withDefaults(
    defineProps<{
        status: ResourceStatus;
        compact?: boolean;
    }>(),
    {
        compact: true,
    },
);

defineEmits<{
    retry: [];
}>();

const { t } = useI18n();
</script>

<template>
    <div
        v-if="status === 'loading'"
        :aria-label="t('ui.loading')"
        role="status"
    >
        <slot name="loading">
            <div class="space-y-3">
                <Skeleton class="h-4 w-1/3" />
                <Skeleton class="h-8 w-2/3" />
                <Skeleton class="h-4 w-1/2" />
            </div>
        </slot>
    </div>
    <ErrorState
        v-else-if="status === 'error'"
        :compact="compact"
        @retry="$emit('retry')"
    />
    <slot v-else />
</template>
