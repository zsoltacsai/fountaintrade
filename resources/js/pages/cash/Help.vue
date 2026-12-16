<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('cash-management::cash.help.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('cash-management::cash.help.title')"
            :description="t('cash-management::cash.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('cash-management::cash.help.registers') }}</p>
            <p>{{ t('cash-management::cash.help.sessions') }}</p>
            <p>{{ t('cash-management::cash.help.closing') }}</p>
            <p>{{ t('cash-management::cash.help.permissions') }}</p>
        </div>
    </PageContainer>
</template>
