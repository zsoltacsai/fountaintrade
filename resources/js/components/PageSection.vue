<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Tone = 'default' | 'editing' | 'muted';

const props = withDefaults(
    defineProps<{
        as?: string;
        title?: string;
        description?: string;
        tone?: Tone;
        flush?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    {
        as: 'section',
        tone: 'default',
        flush: false,
    },
);

const toneClasses: Record<Tone, string> = {
    default: 'bg-card',
    editing: 'bg-card border-primary/40 ring-1 ring-primary/15',
    muted: 'bg-muted/40 shadow-none',
};
</script>

<template>
    <component
        :is="as"
        data-slot="page-section"
        :data-tone="tone"
        :class="
            cn(
                'flex min-w-0 flex-col gap-4 rounded-xl border text-card-foreground shadow-card [&>*]:content-start',
                flush ? 'gap-0 overflow-hidden' : 'p-(--card-padding)',
                toneClasses[tone],
                props.class,
            )
        "
    >
        <header
            v-if="title || $slots.actions"
            class="col-span-full flex flex-wrap items-start justify-between gap-3"
            :class="flush ? 'p-(--card-padding) pb-4' : ''"
        >
            <div class="min-w-0 space-y-1">
                <h2 v-if="title" class="text-section-title">{{ title }}</h2>
                <p v-if="description" class="text-sm text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <div
                v-if="$slots.actions"
                class="flex flex-wrap items-center gap-2"
            >
                <slot name="actions" />
            </div>
        </header>
        <slot />
    </component>
</template>
