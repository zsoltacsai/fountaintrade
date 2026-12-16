<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('pos::pos.help.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('pos::pos.help.title')"
            :description="t('pos::pos.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('pos::pos.help.steps') }}</p>
            <p>{{ t('pos::pos.help.barcode') }}</p>
            <p>{{ t('pos::pos.help.stock') }}</p>
            <p>{{ t('pos::pos.help.cash') }}</p>
            <p>{{ t('pos::pos.help.receipts') }}</p>
            <p>{{ t('pos::pos.help.returns') }}</p>
            <p>{{ t('pos::pos.help.closings') }}</p>
            <p>{{ t('pos::pos.help.permissions') }}</p>
        </div>
    </PageContainer>
</template>
