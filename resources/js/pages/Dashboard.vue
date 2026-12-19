<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Banknote,
    PackageSearch,
    RefreshCw,
    ShoppingBag,
    Truck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MiniBars from '@/components/charts/MiniBars.vue';
import LowStockCard from '@/components/dashboard/LowStockCard.vue';
import OnboardingCard from '@/components/dashboard/OnboardingCard.vue';
import RecentSalesCard from '@/components/dashboard/RecentSalesCard.vue';
import SalesSeriesCard from '@/components/dashboard/SalesSeriesCard.vue';
import StatCard from '@/components/dashboard/StatCard.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { useJsonResource } from '@/composables/useJsonResource';
import { dashboard } from '@/routes';
import {
    lowStock as lowStockRoute,
    openPurchasing as openPurchasingRoute,
    summary as summaryRoute,
} from '@/routes/dashboard';
import type {
    DashboardWidgets,
    LowStockPayload,
    OpenPurchasingPayload,
    OnboardingSummary,
    SalesSummary,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'common.dashboard',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    nameDays: string[] | null;
    widgets: DashboardWidgets;
    timezone: string;
    onboarding?: OnboardingSummary | null;
}>();

const { t, intlLocale, formatCurrency, formatNumber } = useI18n();

const summary = useJsonResource<SalesSummary>(() =>
    props.widgets.revenue ? summaryRoute.url() : null,
);
const lowStock = useJsonResource<LowStockPayload>(() =>
    props.widgets.low_stock ? lowStockRoute.url() : null,
);
const openPurchasing = useJsonResource<OpenPurchasingPayload>(() =>
    props.widgets.open_purchasing ? openPurchasingRoute.url() : null,
);

const anyVisible = computed(() => Object.values(props.widgets).some(Boolean));
const refreshKey = ref(0);

function refresh(): void {
    refreshKey.value++;

    if (props.widgets.revenue) {
        void summary.reload();
    }

    if (props.widgets.low_stock) {
        void lowStock.reload();
    }

    if (props.widgets.open_purchasing) {
        void openPurchasing.reload();
    }
}

const weekday = (date: string): string =>
    new Intl.DateTimeFormat(intlLocale.value, {
        weekday: 'narrow',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));

const sparkline = computed(() => summary.data.value?.sparkline ?? []);

const weekNote = computed(() => {
    const data = summary.data.value;

    if (!data) {
        return undefined;
    }

    const week = t('dashboard.revenue.week', {
        amount: formatCurrency(data.week.gross),
    });

    return data.other_currencies.length > 0
        ? `${week}. ${t('dashboard.other_currencies', { currencies: data.other_currencies.join(', ') })}`
        : week;
});

const salesCount = computed(() =>
    summary.data.value
        ? formatNumber(summary.data.value.today.count)
        : undefined,
);

const nameDayText = computed(() => {
    if (props.nameDays === null) {
        return null;
    }

    return `${t('dashboard.name_days')}: ${
        props.nameDays.length > 0
            ? props.nameDays.join(', ')
            : t('dashboard.name_days_empty')
    }`;
});
</script>

<template>
    <Head :title="t('common.dashboard')" />

    <div
        class="mx-auto flex w-full max-w-[90rem] flex-col gap-6 px-(--page-padding) py-(--page-padding) max-sm:px-4"
    >
        <PageHeader :title="t('common.dashboard')">
            <template v-if="nameDayText" #meta>
                <p class="text-sm text-muted-foreground">{{ nameDayText }}</p>
            </template>
            <template v-if="anyVisible" #actions>
                <Button
                    variant="outline"
                    size="sm"
                    data-test="dashboard-refresh"
                    @click="refresh"
                >
                    <RefreshCw aria-hidden="true" />
                    {{ t('dashboard.refresh') }}
                </Button>
            </template>
        </PageHeader>

        <OnboardingCard v-if="onboarding" :summary="onboarding" />

        <div
            v-if="!anyVisible"
            class="rounded-xl border bg-card shadow-card"
            data-test="dashboard-empty"
        >
            <EmptyState
                :title="t('dashboard.none.title')"
                :description="t('dashboard.none.description')"
            />
        </div>

        <template v-else>
            <section
                class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,15rem),1fr))] gap-4"
                :aria-label="t('dashboard.kpis')"
            >
                <template v-if="widgets.revenue">
                    <StatCard
                        :title="t('dashboard.revenue.today')"
                        :icon="Banknote"
                        :status="summary.status.value"
                        :value="
                            summary.data.value
                                ? formatCurrency(summary.data.value.today.gross)
                                : undefined
                        "
                        :change="summary.data.value?.today.gross_change"
                        :change-label="t('dashboard.vs_yesterday')"
                        :note="weekNote"
                        @retry="summary.reload"
                    >
                        <template #aside>
                            <MiniBars
                                v-if="sparkline.length > 0"
                                :values="sparkline.map((day) => day.gross)"
                                :labels="
                                    sparkline.map((day) => weekday(day.date))
                                "
                                :summary="t('dashboard.revenue.sparkline')"
                            />
                        </template>
                    </StatCard>
                    <StatCard
                        :title="t('dashboard.sales.title')"
                        :icon="ShoppingBag"
                        :status="summary.status.value"
                        :value="salesCount"
                        :change="summary.data.value?.today.count_change"
                        :change-label="t('dashboard.vs_yesterday')"
                        :note="t('dashboard.sales.note')"
                        @retry="summary.reload"
                    />
                </template>
                <StatCard
                    v-if="widgets.low_stock"
                    :title="t('dashboard.low_stock.kpi')"
                    :icon="PackageSearch"
                    :status="lowStock.status.value"
                    :value="
                        lowStock.data.value
                            ? formatNumber(lowStock.data.value.total)
                            : undefined
                    "
                    :note="t('dashboard.low_stock.note')"
                    @retry="lowStock.reload"
                />
                <StatCard
                    v-if="widgets.open_purchasing"
                    :title="t('dashboard.purchasing.title')"
                    :icon="Truck"
                    :status="openPurchasing.status.value"
                    :value="
                        openPurchasing.data.value
                            ? formatNumber(openPurchasing.data.value.count)
                            : undefined
                    "
                    :note="t('dashboard.purchasing.note')"
                    @retry="openPurchasing.reload"
                />
            </section>

            <section
                v-if="widgets.revenue || widgets.low_stock"
                class="grid gap-4 xl:grid-cols-3"
            >
                <LowStockCard
                    v-if="widgets.low_stock"
                    :status="lowStock.status.value"
                    :data="lowStock.data.value"
                    @retry="lowStock.reload"
                />
                <SalesSeriesCard
                    v-if="widgets.revenue"
                    :key="refreshKey"
                    :class="
                        widgets.low_stock ? 'xl:col-span-2' : 'xl:col-span-3'
                    "
                />
            </section>

            <RecentSalesCard
                v-if="widgets.recent_sales"
                :key="refreshKey"
                :timezone="timezone"
            />
        </template>
    </div>
</template>
