<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Width = 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | 'full';

const props = withDefaults(
    defineProps<{
        width?: Width;
        class?: HTMLAttributes['class'];
    }>(),
    {
        width: '6xl',
    },
);

const widthClasses: Record<Width, string> = {
    xl: 'max-w-xl',
    '2xl': 'max-w-2xl',
    '3xl': 'max-w-3xl',
    '4xl': 'max-w-4xl',
    '5xl': 'max-w-5xl',
    '6xl': 'max-w-6xl',
    full: 'max-w-none',
};
</script>

<template>
    <div
        data-slot="page-container"
        :class="
            cn(
                'mx-auto flex w-full min-w-0 flex-col gap-6 p-(--page-padding) max-sm:p-4',
                widthClasses[width],
                props.class,
            )
        "
    >
        <slot />
    </div>
</template>
