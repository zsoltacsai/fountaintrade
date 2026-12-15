<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    values: number[];
    labels: string[];
    summary: string;
}>();

const max = computed(() => Math.max(1, ...props.values));
</script>

<template>
    <div class="w-full" role="img" :aria-label="summary">
        <div class="flex h-14 items-end gap-1.5" aria-hidden="true">
            <span
                v-for="(value, index) in values"
                :key="index"
                class="flex-1 rounded-sm transition-[height]"
                :class="
                    index === values.length - 1 ? 'bg-primary' : 'bg-primary/20'
                "
                :style="{
                    height: `${Math.max(8, Math.round((value / max) * 100))}%`,
                }"
            />
        </div>
        <div
            class="mt-1 flex gap-1.5 text-[10px] leading-none text-muted-foreground"
            aria-hidden="true"
        >
            <span
                v-for="(label, index) in labels"
                :key="index"
                class="flex-1 text-center"
                >{{ label }}</span
            >
        </div>
    </div>
</template>
