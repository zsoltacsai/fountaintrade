<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, PackageX, TriangleAlert } from '@lucide/vue';
import DataState from '@/components/dashboard/DataState.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import type { ResourceStatus } from '@/composables/useJsonResource';
import type { LowStockPayload } from '@/types';

defineProps<{
    status: ResourceStatus;
    data: LowStockPayload | null;
}>();

defineEmits<{
    retry: [];
}>();

const { t, formatNumber } = useI18n();

const quantity = (value: string): string =>
    formatNumber(value, { maximumFractionDigits: 3 });
</script>

<template>
    <Card class="min-w-0" data-test="low-stock-card">
        <CardHeader class="flex-row items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-warning-soft text-warning-soft-foreground"
                >
                    <TriangleAlert class="size-5" aria-hidden="true" />
                </span>
                <CardTitle as="h2">{{
                    t('dashboard.low_stock.title')
                }}</CardTitle>
            </div>
            <Link
                href="/app/inventory/low-stock"
                class="rounded-md text-sm font-medium text-primary hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
            >
                {{ t('dashboard.view_all') }}
            </Link>
        </CardHeader>
        <CardContent>
            <DataState
                :status="status"
                :compact="false"
                @retry="$emit('retry')"
            >
                <template #loading>
                    <div class="space-y-4">
                        <div
                            v-for="row in 4"
                            :key="row"
                            class="flex items-center gap-3"
                        >
                            <Skeleton class="size-10 rounded-lg" />
                            <div class="flex-1 space-y-2">
                                <Skeleton class="h-4 w-2/3" />
                                <Skeleton class="h-3 w-1/3" />
                            </div>
                        </div>
                    </div>
                </template>
                <EmptyState
                    v-if="!data || data.items.length === 0"
                    :icon="PackageX"
                    :title="t('dashboard.low_stock.empty.title')"
                    :description="t('dashboard.low_stock.empty.description')"
                    compact
                />
                <ul v-else class="-mx-2 divide-y divide-border/60">
                    <li
                        v-for="item in data.items"
                        :key="`${item.product_id}-${item.location}`"
                    >
                        <Link
                            href="/app/inventory/low-stock"
                            class="group flex items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                        >
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-sm font-semibold text-muted-foreground"
                                aria-hidden="true"
                                >{{
                                    (item.name ?? '?').slice(0, 1).toUpperCase()
                                }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ item.name ?? item.sku ?? '—' }}</span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    {{
                                        t('dashboard.low_stock.remaining', {
                                            quantity: `${quantity(item.quantity)}${item.unit ? ' ' + item.unit : ''}`,
                                        })
                                    }}
                                    <template v-if="item.location">
                                        · {{ item.location }}</template
                                    >
                                </span>
                            </span>
                            <StatusBadge
                                v-if="item.out_of_stock"
                                tone="danger"
                                >{{ t('dashboard.low_stock.out') }}</StatusBadge
                            >
                            <ChevronRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </DataState>
        </CardContent>
    </Card>
</template>
