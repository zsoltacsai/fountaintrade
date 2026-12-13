<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';

defineProps<{
    connections: unknown[];
}>();

const { t } = useI18n();
</script>

<template>
    <Head :title="t('channels::channels.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('channels::channels.title')"
            :description="t('channels::channels.description')"
        />

        <p class="text-sm" data-test="channels-empty">
            {{ t('channels::channels.overview.empty') }}
        </p>
        <p class="text-sm text-muted-foreground">
            {{ t('channels::channels.overview.coming') }}
        </p>

        <div class="flex gap-4 text-sm">
            <Link href="/app/channels/help" class="underline">
                {{ t('channels::channels.overview.help_link') }}
            </Link>
        </div>
    </div>
</template>
