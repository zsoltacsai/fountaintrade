<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
const { isActive } = useFeatures();
</script>

<template>
    <Head :title="t('purchasing::purchasing.help.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('purchasing::purchasing.help.title')"
            :description="t('purchasing::purchasing.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('purchasing::purchasing.help.suppliers') }}</p>
            <p v-if="isActive('purchasing.orders')">
                {{ t('purchasing::purchasing.help.orders') }}
            </p>
            <p>{{ t('purchasing::purchasing.help.receipts') }}</p>
            <p>{{ t('purchasing::purchasing.help.stock') }}</p>
            <p>{{ t('purchasing::purchasing.help.permissions') }}</p>
        </div>
    </div>
</template>
