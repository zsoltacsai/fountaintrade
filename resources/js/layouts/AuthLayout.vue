<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

const {
    title = '',
    description = '',
    maxWidth = 'sm',
} = defineProps<{
    title?: string;
    description?: string;
    maxWidth?: 'sm' | '3xl';
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :max-width="maxWidth">
        <slot />
    </AuthLayout>
</template>
