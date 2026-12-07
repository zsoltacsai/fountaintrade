<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { overview } from '@/routes/billing';

type Banner = {
    kind: string;
    ends_at: string | null;
    days_left: number | null;
};

const page = usePage<{ billing_banner?: Banner | null }>();
const { t, formatDate } = useI18n();

const banner = computed(() => page.props.billing_banner ?? null);

const message = computed(() => {
    const current = banner.value;

    if (current === null) {
        return '';
    }

    const date = current.ends_at === null ? '' : formatDate(current.ends_at);

    switch (current.kind) {
        case 'trial':
            return t('billing::billing.banner.trial', { date });
        case 'grace':
            return t('billing::billing.banner.grace', { date });
        case 'comped':
            return t('billing::billing.banner.comped', { date });
        default:
            return t('billing::billing.banner.read_only');
    }
});
</script>

<template>
    <div
        v-if="banner !== null"
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 border-b bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
    >
        <span>{{ message }}</span>
        <Link :href="overview.url()" class="font-medium underline">
            {{ t('billing::billing.banner.action') }}
        </Link>
    </div>
</template>
