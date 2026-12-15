<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

export type StatusTone =
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral'
    | 'primary';

const props = withDefaults(
    defineProps<{
        tone?: StatusTone;
        dot?: boolean;
    }>(),
    {
        tone: 'neutral',
        dot: true,
    },
);

const dotClass = computed(
    () =>
        ({
            success: 'bg-success',
            warning: 'bg-warning',
            danger: 'bg-danger',
            info: 'bg-info',
            neutral: 'bg-muted-foreground',
            primary: 'bg-primary',
        })[props.tone],
);
</script>

<template>
    <Badge :variant="tone" class="gap-1.5 px-2.5 py-0.5">
        <span
            v-if="dot"
            class="size-1.5 shrink-0 rounded-full"
            :class="dotClass"
            aria-hidden="true"
        />
        <slot />
    </Badge>
</template>
