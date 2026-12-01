<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('invoicing::invoicing.help.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('invoicing::invoicing.help.title')"
            :description="t('invoicing::invoicing.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('invoicing::invoicing.help.buyer') }}</p>
            <p>{{ t('invoicing::invoicing.help.lines') }}</p>
            <p>{{ t('invoicing::invoicing.help.permissions') }}</p>
        </div>
    </div>
</template>
