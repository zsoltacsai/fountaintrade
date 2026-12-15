<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import { index as lotsIndex } from '@/routes/inventory/lots';

type LocationOption = {
    id: number;
    name: string;
};

type LotRow = {
    id: number;
    product_id: number;
    sku: string | null;
    name: string | null;
    lot_number: string;
    expires_on: string | null;
    expired: boolean;
    days_left: number | null;
    quantity: string;
};

type LotFilters = {
    status: string;
    days: number;
};

type LotPagination = {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
};

const props = defineProps<{
    locations: LocationOption[];
    location: LocationOption | null;
    lots: LotRow[];
    filters: LotFilters;
    pagination: LotPagination;
    summary: { expired: number; expiring: number };
}>();

const { t, formatNumber, formatDate } = useI18n();

const locationFilter = ref<number | null>(props.location?.id ?? null);
const statusFilter = ref<string>(props.filters.status);
const daysFilter = ref<number>(props.filters.days);

const applyFilters = (pageNumber = 1): void => {
    router.get(
        lotsIndex.url(),
        {
            location: locationFilter.value ?? undefined,
            status: statusFilter.value,
            days: daysFilter.value,
            page: pageNumber > 1 ? pageNumber : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};

const formatQuantity = (quantity: string): string =>
    formatNumber(quantity, { maximumFractionDigits: 3 });
</script>

<template>
    <Head :title="t('inventory::inventory.lots.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('inventory::inventory.lots.title')"
            :description="t('inventory::inventory.lots.description')"
        />

        <div
            v-if="locations.length === 0"
            class="rounded-lg border border-dashed border-border p-6 text-sm text-muted-foreground"
        >
            {{ t('inventory::inventory.stock.no_active_locations') }}
        </div>

        <template v-else>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="applyFilters()"
            >
                <div class="grid gap-1">
                    <Label for="lots-location">{{
                        t('inventory::inventory.stock.location')
                    }}</Label>
                    <select
                        id="lots-location"
                        v-model="locationFilter"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="applyFilters()"
                    >
                        <option
                            v-for="option in locations"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for="lots-status">{{
                        t('inventory::inventory.lots.filters.status')
                    }}</Label>
                    <select
                        id="lots-status"
                        v-model="statusFilter"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="applyFilters()"
                    >
                        <option value="expiring">
                            {{
                                t('inventory::inventory.lots.filters.expiring')
                            }}
                        </option>
                        <option value="expired">
                            {{ t('inventory::inventory.lots.filters.expired') }}
                        </option>
                        <option value="all">
                            {{ t('inventory::inventory.lots.filters.all') }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for="lots-days">{{
                        t('inventory::inventory.lots.filters.days')
                    }}</Label>
                    <Input
                        id="lots-days"
                        v-model.number="daysFilter"
                        type="number"
                        min="1"
                        max="365"
                        class="w-28"
                    />
                </div>
                <Button type="submit" variant="outline">{{
                    t('inventory::inventory.lots.filters.apply')
                }}</Button>
            </form>

            <div class="grid gap-3 sm:grid-cols-2">
                <div
                    class="rounded-lg border border-border p-4"
                    data-test="lots-summary-expired"
                >
                    <div class="text-sm text-muted-foreground">
                        {{ t('inventory::inventory.lots.summary.expired') }}
                    </div>
                    <div class="text-2xl font-semibold text-destructive">
                        {{ summary.expired }}
                    </div>
                </div>
                <div
                    class="rounded-lg border border-border p-4"
                    data-test="lots-summary-expiring"
                >
                    <div class="text-sm text-muted-foreground">
                        {{
                            t('inventory::inventory.lots.summary.expiring', {
                                days: filters.days,
                            })
                        }}
                    </div>
                    <div class="text-2xl font-semibold text-amber-600">
                        {{ summary.expiring }}
                    </div>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t('inventory::inventory.lots.table.product')
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'inventory::inventory.lots.table.lot_number',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'inventory::inventory.lots.table.expires_on',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right font-medium">
                                {{
                                    t(
                                        'inventory::inventory.lots.table.days_left',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right font-medium">
                                {{
                                    t(
                                        'inventory::inventory.lots.table.quantity',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="lot in lots" :key="lot.id">
                            <TableCell>
                                <div class="font-medium">
                                    {{ lot.name ?? lot.product_id }}
                                </div>
                                <div
                                    class="font-mono text-xs text-muted-foreground"
                                >
                                    {{ lot.sku ?? '' }}
                                </div>
                            </TableCell>
                            <TableCell class="font-mono">{{
                                lot.lot_number
                            }}</TableCell>
                            <TableCell>
                                <template v-if="lot.expires_on">
                                    {{ formatDate(lot.expires_on) }}
                                    <span
                                        v-if="lot.expired"
                                        class="ml-2 rounded bg-destructive/10 px-2 py-0.5 text-xs text-destructive"
                                    >
                                        {{
                                            t(
                                                'inventory::inventory.lots.expired',
                                            )
                                        }}
                                    </span>
                                </template>
                                <span v-else class="text-muted-foreground">{{
                                    t('inventory::inventory.lots.no_expiry')
                                }}</span>
                            </TableCell>
                            <TableCell class="text-right font-mono">
                                {{ lot.days_left ?? '' }}
                            </TableCell>
                            <TableCell class="text-right font-mono">
                                {{ formatQuantity(lot.quantity) }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="lots.length === 0">
                            <TableCell
                                colspan="5"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('inventory::inventory.lots.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div
                v-if="pagination.last_page > 1"
                class="flex items-center justify-between text-sm text-muted-foreground"
            >
                <span>{{
                    t('inventory::inventory.stock.pagination.summary', {
                        page: pagination.page,
                        pages: pagination.last_page,
                        total: pagination.total,
                    })
                }}</span>
                <div class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="pagination.page <= 1"
                        @click="applyFilters(pagination.page - 1)"
                    >
                        {{
                            t('inventory::inventory.stock.pagination.previous')
                        }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="pagination.page >= pagination.last_page"
                        @click="applyFilters(pagination.page + 1)"
                    >
                        {{ t('inventory::inventory.stock.pagination.next') }}
                    </Button>
                </div>
            </div>
        </template>
    </div>
</template>
