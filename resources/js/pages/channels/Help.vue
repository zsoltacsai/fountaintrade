<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('channels::channels.help.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('channels::channels.help.title')"
            :description="t('channels::channels.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('channels::channels.help.connections') }}</p>
            <p>{{ t('channels::channels.help.permissions') }}</p>
        </div>
    </div>
</template>
