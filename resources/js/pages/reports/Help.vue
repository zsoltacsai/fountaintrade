<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('reports::reports.help.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('reports::reports.help.title')"
            :description="t('reports::reports.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('reports::reports.help.sales') }}</p>
            <p>{{ t('reports::reports.help.purchases') }}</p>
            <p>{{ t('reports::reports.help.invoices') }}</p>
            <p>{{ t('reports::reports.help.stock') }}</p>
            <p>{{ t('reports::reports.help.export') }}</p>
            <p>{{ t('reports::reports.help.permissions') }}</p>
        </div>
    </div>
</template>
