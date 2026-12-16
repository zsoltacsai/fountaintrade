<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    label?: string;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <nav
        data-slot="action-link-bar"
        :aria-label="label"
        :class="cn('flex flex-wrap items-center gap-2', props.class)"
    >
        <slot />
    </nav>
</template>
