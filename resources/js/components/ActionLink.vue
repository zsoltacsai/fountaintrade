<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';

type Variant = 'outline' | 'default' | 'secondary' | 'soft';

withDefaults(
    defineProps<{
        href: string;
        icon?: Component;
        native?: boolean;
        variant?: Variant;
    }>(),
    {
        variant: 'outline',
    },
);
</script>

<template>
    <Button :variant="variant" size="sm" as-child data-slot="action-link">
        <a v-if="native" :href="href">
            <component :is="icon" v-if="icon" aria-hidden="true" />
            <slot />
        </a>
        <Link v-else :href="href">
            <component :is="icon" v-if="icon" aria-hidden="true" />
            <slot />
        </Link>
    </Button>
</template>
