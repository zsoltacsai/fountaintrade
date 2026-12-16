<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('manufacturing::manufacturing.help.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('manufacturing::manufacturing.help.title')"
            :description="t('manufacturing::manufacturing.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('manufacturing::manufacturing.help.modes') }}</p>
            <p>{{ t('manufacturing::manufacturing.help.settings') }}</p>
            <p>{{ t('manufacturing::manufacturing.help.permissions') }}</p>
            <p>{{ t('manufacturing::manufacturing.help.reports') }}</p>
        </div>
    </PageContainer>
</template>
