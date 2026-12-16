<script setup lang="ts">
import { useAttrs } from 'vue';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const model = defineModel<unknown>();
const attrs = useAttrs();
</script>

<template>
    <select
        v-bind="{ ...attrs, class: undefined }"
        v-model="model"
        data-slot="native-select"
        :class="
            cn(
                'h-10 rounded-lg border border-input bg-card px-3 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive',
                attrs.class as string | undefined,
            )
        "
    >
        <slot />
    </select>
</template>
