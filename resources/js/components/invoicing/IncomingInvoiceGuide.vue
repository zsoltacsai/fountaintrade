<script setup lang="ts">
import PageSection from '@/components/PageSection.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
</script>

<template>
    <PageSection class="grid gap-3" data-test="incoming-guide">
        <h2 class="text-base font-semibold">
            {{ t('invoicing-hu::incoming.guide.title') }}
        </h2>
        <p class="text-sm text-muted-foreground">
            {{ t('invoicing-hu::incoming.guide.intro') }}
        </p>
        <ol class="list-decimal space-y-1 pl-5 text-sm">
            <li>{{ t('invoicing-hu::incoming.guide.step_1') }}</li>
            <li>{{ t('invoicing-hu::incoming.guide.step_2') }}</li>
            <li>{{ t('invoicing-hu::incoming.guide.step_3') }}</li>
            <li>{{ t('invoicing-hu::incoming.guide.step_4') }}</li>
        </ol>
        <p class="text-sm text-muted-foreground">
            {{ t('invoicing-hu::incoming.guide.unverified') }}
        </p>
    </PageSection>
</template>
