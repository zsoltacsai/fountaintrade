<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Columns = 1 | 2 | 3 | 4;

const props = withDefaults(
    defineProps<{
        as?: string;
        columns?: Columns;
        class?: HTMLAttributes['class'];
    }>(),
    {
        as: 'div',
        columns: 2,
    },
);

const columnClasses: Record<Columns, string> = {
    1: '',
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
};
</script>

<template>
    <component
        :is="as"
        data-slot="form-grid"
        :class="
            cn(
                'grid gap-4 [&>*]:min-w-0 [&>*]:content-start',
                columnClasses[columns],
                props.class,
            )
        "
    >
        <slot />
    </component>
</template>
