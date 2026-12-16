<script setup lang="ts">
import { Check } from '@lucide/vue';

defineProps<{
    label: string;
    steps: { key: string; label: string }[];
    current: number;
}>();
</script>

<template>
    <nav :aria-label="label" data-slot="step-indicator">
        <ol class="flex flex-wrap gap-x-2 gap-y-3">
            <li
                v-for="(step, index) in steps"
                :key="step.key"
                class="flex items-center gap-2 text-sm"
                :aria-current="index + 1 === current ? 'step' : undefined"
                :data-state="
                    index + 1 < current
                        ? 'done'
                        : index + 1 === current
                          ? 'current'
                          : 'upcoming'
                "
            >
                <span
                    class="flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-semibold"
                    :class="
                        index + 1 < current
                            ? 'border-primary bg-primary text-primary-foreground'
                            : index + 1 === current
                              ? 'border-primary bg-primary-soft text-primary-soft-foreground'
                              : 'border-border text-muted-foreground'
                    "
                >
                    <Check v-if="index + 1 < current" class="size-4" />
                    <template v-else>{{ index + 1 }}</template>
                </span>
                <span
                    :class="
                        index + 1 === current
                            ? 'font-semibold'
                            : 'text-muted-foreground'
                    "
                    >{{ step.label }}</span
                >
                <span
                    v-if="index < steps.length - 1"
                    class="mx-1 hidden h-px w-6 bg-border sm:block"
                    aria-hidden="true"
                />
            </li>
        </ol>
    </nav>
</template>
