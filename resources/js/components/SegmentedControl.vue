<script setup lang="ts" generic="T extends string">
import { ref } from 'vue';

const props = defineProps<{
    options: { value: T; label: string }[];
    label: string;
    size?: 'default' | 'lg';
}>();

const model = defineModel<T>({ required: true });
const buttons = ref<HTMLButtonElement[]>([]);

function move(offset: number, from: number): void {
    const next = (from + offset + props.options.length) % props.options.length;

    model.value = props.options[next].value;
    buttons.value[next]?.focus();
}

function onKey(event: KeyboardEvent, index: number): void {
    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        event.preventDefault();
        move(1, index);
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1, index);
    }
}
</script>

<template>
    <div
        role="radiogroup"
        :aria-label="label"
        class="rounded-lg bg-muted p-1"
        :class="size === 'lg' ? 'flex w-full' : 'inline-flex'"
    >
        <button
            v-for="(option, index) in options"
            :key="option.value"
            :ref="(element) => (buttons[index] = element as HTMLButtonElement)"
            type="button"
            role="radio"
            :aria-checked="model === option.value"
            :tabindex="model === option.value ? 0 : -1"
            class="rounded-md font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
            :class="[
                size === 'lg'
                    ? 'min-h-12 flex-1 px-4 py-3 text-base'
                    : 'px-3 py-1.5 text-sm',
                model === option.value
                    ? 'bg-card text-foreground shadow-xs'
                    : 'text-muted-foreground hover:text-foreground',
            ]"
            @click="model = option.value"
            @keydown="onKey($event, index)"
        >
            {{ option.label }}
        </button>
    </div>
</template>
