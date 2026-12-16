<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';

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

        <div class="flex gap-4 text-sm">
            <Link
                v-if="can_manage_settings"
                href="/app/manufacturing/settings"
                class="underline"
            >
                {{ t('manufacturing::manufacturing.overview.settings_link') }}
            </Link>
            <Link
                v-if="can_view_boms"
                href="/app/manufacturing/boms"
                class="underline"
            >
                {{ t('manufacturing::boms.nav') }}
            </Link>
            <Link
                v-if="can_view_orders"
                href="/app/manufacturing/orders"
                class="underline"
            >
                {{ t('manufacturing::orders.nav') }}
            </Link>
            <Link
                v-if="can_view_shortages"
                href="/app/manufacturing/shortages"
                class="underline"
            >
                {{ t('manufacturing::shortages.nav') }}
            </Link>
            <Link
                v-if="can_view_reports"
                href="/app/manufacturing/reports"
                class="underline"
            >
                {{ t('manufacturing::reports.nav') }}
            </Link>
            <Link href="/app/manufacturing/help" class="underline">
                {{ t('manufacturing::manufacturing.overview.help_link') }}
            </Link>
        </div>
    </PageContainer>
</template>
