<script setup lang="ts">
import { ref } from 'vue';
import { computed } from 'vue';
import LineChart from '@/components/charts/LineChart.vue';
import type { ChartSeries } from '@/components/charts/LineChart.vue';
import DataState from '@/components/dashboard/DataState.vue';
import EmptyState from '@/components/EmptyState.vue';
import SegmentedControl from '@/components/SegmentedControl.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import { useJsonResource } from '@/composables/useJsonResource';
import { minorToDecimalString } from '@/lib/intl';
import { series as seriesRoute } from '@/routes/dashboard';
import type { SalesSeries, SeriesGranularity } from '@/types';

const { t, intlLocale, formatCurrency } = useI18n();

const granularity = ref<SeriesGranularity>('day');

const url = computed(() =>
    seriesRoute.url({ query: { granularity: granularity.value } }),
);
const { data, status, reload } = useJsonResource<SalesSeries>(url);

const options = computed(() => [
    { value: 'day' as const, label: t('dashboard.series.day') },
    { value: 'week' as const, label: t('dashboard.series.week') },
    { value: 'month' as const, label: t('dashboard.series.month') },
]);

const money = (amount: number): string =>
    formatCurrency({
        amount,
        currency: data.value?.currency.code ?? 'HUF',
        fractionDigits: data.value?.currency.fraction_digits ?? 0,
    });

const axis = (amount: number): string => {
    const digits = data.value?.currency.fraction_digits ?? 0;

    return new Intl.NumberFormat(intlLocale.value, {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(Number(minorToDecimalString(Math.round(amount), digits)));
};

const date = (value: string, options: Intl.DateTimeFormatOptions): string =>
    new Intl.DateTimeFormat(intlLocale.value, {
        timeZone: 'UTC',
        ...options,
    }).format(new Date(`${value}T00:00:00Z`));

function addDays(value: string, days: number): string {
    const next = new Date(`${value}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + days);

    return next.toISOString().slice(0, 10);
}

const labels = computed(() =>
    (data.value?.current ?? []).map((bucket) =>
        data.value?.granularity === 'month'
            ? date(bucket.start, { month: 'short' })
            : date(bucket.start, { month: 'short', day: 'numeric' }),
    ),
);

const titles = computed(() =>
    (data.value?.current ?? []).map((bucket, index) => {
        const previous = data.value?.previous[index];
        const format = (start: string): string => {
            if (data.value?.granularity === 'month') {
                return date(start, { month: 'long', year: 'numeric' });
            }

            if (data.value?.granularity === 'week') {
                return `${date(start, { month: 'short', day: 'numeric' })} – ${date(addDays(start, 6), { month: 'short', day: 'numeric' })}`;
            }

            return date(start, {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
            });
        };

        return previous
            ? `${format(bucket.start)} · ${t('dashboard.series.previous_short', { period: format(previous.start) })}`
            : format(bucket.start);
    }),
);

const chartSeries = computed<ChartSeries[]>(() => [
    {
        id: 'previous',
        label: t('dashboard.series.previous'),
        values: (data.value?.previous ?? []).map((bucket) => bucket.gross),
        dashed: true,
        muted: true,
    },
    {
        id: 'current',
        label: t('dashboard.series.current'),
        values: (data.value?.current ?? []).map((bucket) => bucket.gross),
    },
]);

const total = computed(() =>
    (data.value?.current ?? []).reduce((sum, bucket) => sum + bucket.gross, 0),
);
const previousTotal = computed(() =>
    (data.value?.previous ?? []).reduce((sum, bucket) => sum + bucket.gross, 0),
);
const otherCurrencies = computed(() => data.value?.other_currencies ?? []);
const isEmpty = computed(() => total.value === 0 && previousTotal.value === 0);

const ariaLabel = computed(() =>
    t('dashboard.series.aria', {
        period:
            options.value.find((option) => option.value === granularity.value)
                ?.label ?? '',
        total: money(total.value),
    }),
);
</script>

<template>
    <Card class="min-w-0" data-test="sales-series-card">
        <CardHeader
            class="flex-row flex-wrap items-start justify-between gap-3"
        >
            <div class="space-y-1">
                <CardTitle as="h2">{{ t('dashboard.series.title') }}</CardTitle>
                <p
                    v-if="status === 'ready' && !isEmpty"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('dashboard.series.total', { amount: money(total) }) }}
                </p>
                <p
                    v-if="otherCurrencies.length > 0"
                    class="text-sm text-muted-foreground"
                    data-test="other-currencies-note"
                >
                    {{
                        t('dashboard.other_currencies', {
                            currencies: otherCurrencies.join(', '),
                        })
                    }}
                </p>
            </div>
            <SegmentedControl
                v-model="granularity"
                :options="options"
                :label="t('dashboard.series.granularity')"
            />
        </CardHeader>
        <CardContent>
            <DataState :status="status" :compact="false" @retry="reload">
                <template #loading>
                    <Skeleton class="h-[260px] w-full rounded-lg" />
                </template>
                <EmptyState
                    v-if="isEmpty"
                    :title="t('dashboard.series.empty.title')"
                    :description="t('dashboard.series.empty.description')"
                />
                <template v-else>
                    <LineChart
                        :series="chartSeries"
                        :labels="labels"
                        :tooltip-titles="titles"
                        :format-value="money"
                        :format-axis="axis"
                        :label="ariaLabel"
                    />
                    <div
                        class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-0.5 w-4 rounded bg-chart-1"
                                aria-hidden="true"
                            />
                            {{ t('dashboard.series.current') }}
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-0.5 w-4 rounded border-t-2 border-dashed border-chart-2"
                                aria-hidden="true"
                            />
                            {{ t('dashboard.series.previous') }}
                        </span>
                    </div>
                </template>
            </DataState>
        </CardContent>
    </Card>
</template>
