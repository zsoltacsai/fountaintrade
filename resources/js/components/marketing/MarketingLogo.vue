<script setup lang="ts">
import { cn } from '@/lib/utils';

defineProps<{
    onBrand?: boolean;
}>();
</script>

<template>
    <span
        :class="
            cn(
                'flex size-9 items-center justify-center rounded-full',
                onBrand
                    ? 'bg-brand-accent text-brand-accent-foreground'
                    : 'bg-brand text-brand-accent',
            )
        "
    >
        <svg
            viewBox="0 0 20 20"
            class="size-5"
            fill="currentColor"
            aria-hidden="true"
        >
            <rect x="3" y="10" width="3" height="7" rx="1.5" />
            <rect x="8.5" y="3" width="3" height="14" rx="1.5" />
            <rect x="14" y="7" width="3" height="10" rx="1.5" />
        </svg>
    </span>
</template>
