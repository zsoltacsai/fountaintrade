<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink, ReceiptText } from '@lucide/vue';
import { computed } from 'vue';
import DataState from '@/components/dashboard/DataState.vue';
import DataTable from '@/components/DataTable.vue';
import type { DataColumn } from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import { useJsonResource } from '@/composables/useJsonResource';
import { recentSales } from '@/routes/dashboard';
import { index as posIndex } from '@/routes/pos';
import type { RecentSale, RecentSalesPayload } from '@/types';

const props = defineProps<{
    timezone: string;
}>();

const { t, intlLocale, formatCurrency, formatDateTime } = useI18n();
const { data, status, reload } = useJsonResource<RecentSalesPayload>(() =>
    recentSales.url(),
);

const rows = computed<RecentSale[]>(() => data.value?.items ?? []);

const columns = computed<DataColumn<RecentSale>[]>(() => [
    {
        key: 'receipt_number',
        label: t('dashboard.recent.receipt'),
        required: true,
    },
    { key: 'completed_at', label: t('dashboard.recent.time') },
    { key: 'first_line', label: t('dashboard.recent.items'), hideBelow: 'md' },
    {
        key: 'payment_method',
        label: t('dashboard.recent.payment'),
        hideBelow: 'sm',
    },
    {
        key: 'gross',
        label: t('dashboard.recent.total'),
        align: 'right',
        required: true,
    },
    { key: 'actions', label: '', required: true },
]);

const when = (value: string): string =>
    formatDateTime(value, {
        timeZone: props.timezone,
        dateStyle: 'medium',
        timeStyle: 'short',
    });

const whenShort = (value: string): string =>
    new Intl.DateTimeFormat(intlLocale.value, {
        timeZone: props.timezone,
        month: 'numeric',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
</script>

<template>
    <Card class="min-w-0" data-test="recent-sales-card">
        <CardHeader class="flex-row items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary-soft-foreground"
                >
                    <ReceiptText class="size-5" aria-hidden="true" />
                </span>
                <CardTitle as="h2">{{ t('dashboard.recent.title') }}</CardTitle>
            </div>
            <Link
                :href="posIndex()"
                class="rounded-md text-sm font-medium text-primary hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
            >
                {{ t('dashboard.view_all') }}
            </Link>
        </CardHeader>
        <CardContent>
            <DataState :status="status" :compact="false" @retry="reload">
                <template #loading>
                    <div class="space-y-3">
                        <Skeleton
                            v-for="row in 5"
                            :key="row"
                            class="h-10 w-full"
                        />
                    </div>
                </template>
                <EmptyState
                    v-if="rows.length === 0"
                    :icon="ReceiptText"
                    :title="t('dashboard.recent.empty.title')"
                    :description="t('dashboard.recent.empty.description')"
                />
                <DataTable
                    v-else
                    :columns="columns"
                    :rows="rows"
                    row-key="id"
                    :caption="t('dashboard.recent.title')"
                    :per-page="5"
                    :toolbar="false"
                >
                    <template #cell-receipt_number="{ row }">
                        <span class="font-medium tabular">{{
                            row.receipt_number ?? `#${row.id}`
                        }}</span>
                    </template>
                    <template #cell-completed_at="{ row }">
                        <span
                            class="whitespace-nowrap text-muted-foreground tabular"
                        >
                            <span class="sm:hidden">{{
                                whenShort(row.completed_at)
                            }}</span>
                            <span class="max-sm:hidden">{{
                                when(row.completed_at)
                            }}</span>
                        </span>
                    </template>
                    <template #cell-first_line="{ row }">
                        <span class="block max-w-64 truncate">
                            {{ row.first_line ?? '—' }}
                            <span
                                v-if="row.line_count > 1"
                                class="text-muted-foreground"
                            >
                                {{
                                    t('dashboard.recent.more_items', {
                                        count: row.line_count - 1,
                                    })
                                }}
                            </span>
                        </span>
                    </template>
                    <template #cell-payment_method="{ row }">
                        <StatusBadge
                            :tone="
                                row.payment_method === 'card'
                                    ? 'primary'
                                    : 'info'
                            "
                        >
                            {{
                                t(
                                    `dashboard.recent.payment_methods.${row.payment_method}`,
                                )
                            }}
                        </StatusBadge>
                    </template>
                    <template #cell-gross="{ row }">
                        <span class="font-medium whitespace-nowrap tabular">{{
                            formatCurrency(row.gross)
                        }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <Button variant="ghost" size="icon-sm" as-child>
                            <Link
                                :href="row.url"
                                :aria-label="
                                    t('dashboard.recent.open', {
                                        receipt:
                                            row.receipt_number ?? `#${row.id}`,
                                    })
                                "
                            >
                                <ExternalLink aria-hidden="true" />
                            </Link>
                        </Button>
                    </template>
                </DataTable>
            </DataState>
        </CardContent>
    </Card>
</template>
