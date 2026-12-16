<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

defineProps<{
    mode: string;
    mode_label: string;
    can_view_boms: boolean;
    can_view_orders: boolean;
    can_view_shortages?: boolean;
    can_view_reports?: boolean;
    can_manage_settings: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <Head :title="t('manufacturing::manufacturing.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('manufacturing::manufacturing.title')"
            :description="t('manufacturing::manufacturing.description')"
        />

        <p class="text-sm" data-test="manufacturing-mode">
            {{ t('manufacturing::manufacturing.overview.mode') }}:
            {{ mode_label }}
        </p>
        <p class="text-sm text-muted-foreground">
            {{ t('manufacturing::manufacturing.overview.coming') }}
        </p>

        <ActionLinkBar>
            <ActionLink
                v-if="can_manage_settings"
                href="/app/manufacturing/settings"
            >
                {{ t('manufacturing::manufacturing.overview.settings_link') }}
            </ActionLink>
            <ActionLink v-if="can_view_boms" href="/app/manufacturing/boms">
                {{ t('manufacturing::boms.nav') }}
            </ActionLink>
            <ActionLink v-if="can_view_orders" href="/app/manufacturing/orders">
                {{ t('manufacturing::orders.nav') }}
            </ActionLink>
            <ActionLink
                v-if="can_view_shortages"
                href="/app/manufacturing/shortages"
            >
                {{ t('manufacturing::shortages.nav') }}
            </ActionLink>
            <ActionLink
                v-if="can_view_reports"
                href="/app/manufacturing/reports"
            >
                {{ t('manufacturing::reports.nav') }}
            </ActionLink>
            <ActionLink href="/app/manufacturing/help">
                {{ t('manufacturing::manufacturing.overview.help_link') }}
            </ActionLink>
        </ActionLinkBar>
    </PageContainer>
</template>
