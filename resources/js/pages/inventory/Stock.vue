<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { help as helpRoute } from '@/routes/inventory';
import { index as lotsIndex } from '@/routes/inventory/lots';
import { index as stockIndex } from '@/routes/inventory/stock';
import { store as storeMovement } from '@/routes/inventory/stock/movements';

type LocationOption = {
    id: number;
    name: string;
    active: boolean;
};

type LocationSummary = {
    id: number;
    name: string;
};

type StockLevelItem = {
    product_id: number;
    sku: string | null;
    name: string | null;
    quantity: string;
    updated_at: string | null;
};

type StockMovementItem = {
    id: number;
    product_id: number;
    sku: string | null;
    name: string | null;
    quantity: string;
    reason: string;
    reason_label: string;
    note: string | null;
    lots: { lot_number: string; expires_on: string | null; quantity: string }[];
    created_at: string | null;
};

type StockFilters = {
    q: string;
    category_id: number | null;
    status: string;
};

type StockPagination = {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
};

type CategoryOption = {
    id: number;
    name: string;
};

type ReasonOption = {
    value: string;
    label: string;
};

const props = defineProps<{
    locations: LocationOption[];
    location: LocationSummary | null;
    levels: StockLevelItem[];
    movements: StockMovementItem[];
    reasons: ReasonOption[];
    canManage: boolean;
    filters: StockFilters;
    pagination: StockPagination;
    categories: CategoryOption[];
    expiring_count: number;
}>();

const { t, formatNumber, formatDate, formatDateTime } = useI18n();

const page = usePage();
const locationError = computed(() => page.props.errors?.location ?? '');

const selectedLocation = ref<number | null>(props.location?.id ?? null);

watch(
    () => props.location,
    (value) => {
        selectedLocation.value = value?.id ?? null;
    },
);

const searchTerm = ref(props.filters.q);
const categoryFilter = ref<number | null>(props.filters.category_id);
const statusFilter = ref<string>(props.filters.status);

const applyFilters = (pageNumber = 1): void => {
    router.get(
        stockIndex.url(),
        {
            location: props.location?.id ?? undefined,
            q: searchTerm.value || undefined,
            category_id: categoryFilter.value ?? undefined,
            status:
                statusFilter.value !== 'all' ? statusFilter.value : undefined,
            page: pageNumber > 1 ? pageNumber : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};

const newOperationKey = (): string =>
    `ui-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;

const movementForm = useForm({
    product_sku: '',
    reason: props.reasons[0]?.value ?? 'receipt',
    quantity: '',
    note: '',
    lot_number: '',
    expires_on: '',
    operation_key: newOperationKey(),
});

const changeLocation = (event: Event): void => {
    const value = Number((event.target as HTMLSelectElement).value);

    if (!Number.isFinite(value) || value <= 0) {
        return;
    }

    router.get(
        stockIndex.url({ query: { location: value } }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const submitMovement = (): void => {
    if (props.location === null) {
        return;
    }

    movementForm.post(storeMovement.url(props.location.id), {
        preserveScroll: true,
        onSuccess: () => {
            movementForm.reset(
                'product_sku',
                'quantity',
                'note',
                'lot_number',
                'expires_on',
            );
            movementForm.operation_key = newOperationKey();
        },
    });
};

const formatQuantity = (quantity: string): string =>
    formatNumber(quantity, { maximumFractionDigits: 3 });

const quantityClass = (quantity: string): string =>
    Number(quantity) < 0 ? 'text-amber-600' : 'text-emerald-600';
</script>

<template>
    <Head :title="t('inventory::inventory.stock.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('inventory::inventory.stock.title')"
            :description="t('inventory::inventory.stock.description')"
        />

        <div class="flex justify-end">
            <Button variant="outline" size="sm" as-child>
                <Link :href="helpRoute()" data-test="stock-help-link">
                    {{ t('inventory::inventory.help.nav') }}
                </Link>
            </Button>
        </div>

        <div
            v-if="locations.length === 0"
            class="rounded-lg border border-dashed border-border p-6 text-sm text-muted-foreground"
        >
            {{ t('inventory::inventory.stock.no_active_locations') }}
        </div>

        <template v-else>
            <div class="flex flex-wrap items-end gap-3">
                <div class="grid gap-2">
                    <Label for="stock-location">{{
                        t('inventory::inventory.stock.location')
                    }}</Label>
                    <select
                        id="stock-location"
                        data-test="stock-location"
                        :value="selectedLocation ?? ''"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="changeLocation"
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
            </div>

            <div
                v-if="expiring_count > 0"
                data-test="expiring-notice"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-500/50 bg-amber-500/10 p-4 text-sm"
            >
                <span>{{
                    t('inventory::inventory.lots.expiring_notice', {
                        count: expiring_count,
                    })
                }}</span>
                <Button variant="outline" size="sm" as-child>
                    <Link
                        :href="
                            lotsIndex.url({
                                query: { location: location?.id },
                            })
                        "
                    >
                        {{ t('inventory::inventory.lots.expiring_link') }}
                    </Link>
                </Button>
            </div>

            <form
                v-if="canManage && location !== null"
                class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
                @submit.prevent="submitMovement"
            >
                <div class="sm:col-span-2">
                    <h2 class="text-sm font-medium">
                        {{ t('inventory::inventory.stock.form.title') }}
                    </h2>
                    <InputError class="mt-1" :message="locationError" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-product-sku">{{
                        t('inventory::inventory.stock.form.product_sku')
                    }}</Label>
                    <Input
                        id="movement-product-sku"
                        data-test="movement-product-sku"
                        v-model="movementForm.product_sku"
                        required
                        :placeholder="
                            t(
                                'inventory::inventory.stock.form.product_sku_placeholder',
                            )
                        "
                    />
                    <InputError :message="movementForm.errors.product_sku" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-reason">{{
                        t('inventory::inventory.stock.form.reason')
                    }}</Label>
                    <select
                        id="movement-reason"
                        data-test="movement-reason"
                        v-model="movementForm.reason"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="reason in reasons"
                            :key="reason.value"
                            :value="reason.value"
                        >
                            {{ reason.label }}
                        </option>
                    </select>
                    <InputError :message="movementForm.errors.reason" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-quantity">{{
                        t('inventory::inventory.stock.form.quantity')
                    }}</Label>
                    <Input
                        id="movement-quantity"
                        data-test="movement-quantity"
                        v-model="movementForm.quantity"
                        required
                        inputmode="decimal"
                        placeholder="0.000"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ t('inventory::inventory.stock.form.quantity_help') }}
                    </p>
                    <InputError :message="movementForm.errors.quantity" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-note">{{
                        t('inventory::inventory.stock.form.note')
                    }}</Label>
                    <Input
                        id="movement-note"
                        v-model="movementForm.note"
                        :placeholder="
                            t(
                                'inventory::inventory.stock.form.note_placeholder',
                            )
                        "
                    />
                    <InputError :message="movementForm.errors.note" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-lot">{{
                        t('inventory::inventory.stock.form.lot_number')
                    }}</Label>
                    <Input
                        id="movement-lot"
                        v-model="movementForm.lot_number"
                        maxlength="64"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            t('inventory::inventory.stock.form.lot_number_help')
                        }}
                    </p>
                    <InputError :message="movementForm.errors.lot_number" />
                </div>

                <div class="grid gap-2">
                    <Label for="movement-expires">{{
                        t('inventory::inventory.stock.form.expires_on')
                    }}</Label>
                    <Input
                        id="movement-expires"
                        v-model="movementForm.expires_on"
                        type="date"
                    />
                    <InputError :message="movementForm.errors.expires_on" />
                    <InputError :message="movementForm.errors.operation_key" />
                </div>

                <div class="flex items-end justify-end sm:col-span-2">
                    <Button
                        type="submit"
                        data-test="movement-submit"
                        :disabled="movementForm.processing"
                    >
                        <Spinner v-if="movementForm.processing" />
                        {{ t('inventory::inventory.stock.form.submit') }}
                    </Button>
                </div>
            </form>

            <div class="flex flex-col gap-3">
                <h2 class="text-sm font-medium">
                    {{ t('inventory::inventory.stock.levels.title') }}
                </h2>
                <form
                    class="flex flex-wrap items-end gap-3"
                    data-test="stock-filters"
                    @submit.prevent="applyFilters()"
                >
                    <div class="grid gap-1">
                        <Label for="stock-filter-q">{{
                            t('inventory::inventory.stock.filters.search')
                        }}</Label>
                        <Input
                            id="stock-filter-q"
                            v-model="searchTerm"
                            :placeholder="
                                t(
                                    'inventory::inventory.stock.filters.search_placeholder',
                                )
                            "
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label for="stock-filter-category">{{
                            t('inventory::inventory.stock.filters.category')
                        }}</Label>
                        <select
                            id="stock-filter-category"
                            v-model="categoryFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters()"
                        >
                            <option :value="null">
                                {{
                                    t('inventory::inventory.stock.filters.all')
                                }}
                            </option>
                            <option
                                v-for="category in categories"
                                :key="category.id"
                                :value="category.id"
                            >
                                {{ category.name }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1">
                        <Label for="stock-filter-status">{{
                            t('inventory::inventory.stock.filters.status')
                        }}</Label>
                        <select
                            id="stock-filter-status"
                            v-model="statusFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters()"
                        >
                            <option value="all">
                                {{
                                    t('inventory::inventory.stock.filters.all')
                                }}
                            </option>
                            <option value="in_stock">
                                {{
                                    t(
                                        'inventory::inventory.stock.filters.in_stock',
                                    )
                                }}
                            </option>
                            <option value="low">
                                {{
                                    t('inventory::inventory.stock.filters.low')
                                }}
                            </option>
                            <option value="zero">
                                {{
                                    t('inventory::inventory.stock.filters.zero')
                                }}
                            </option>
                        </select>
                    </div>
                    <Button type="submit" variant="outline">{{
                        t('inventory::inventory.stock.filters.apply')
                    }}</Button>
                </form>
                <div
                    class="overflow-hidden rounded-xl border bg-card shadow-card"
                >
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.product',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.sku',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.quantity',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.updated_at',
                                        )
                                    }}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="level in levels"
                                :key="level.product_id"
                            >
                                <TableCell class="font-medium">
                                    {{ level.name ?? level.product_id }}
                                </TableCell>
                                <TableCell class="font-mono text-xs">
                                    {{ level.sku ?? '' }}
                                </TableCell>
                                <TableCell class="text-right font-mono">
                                    {{ formatQuantity(level.quantity) }}
                                </TableCell>
                                <TableCell
                                    class="text-right text-muted-foreground"
                                >
                                    {{
                                        level.updated_at
                                            ? formatDateTime(level.updated_at)
                                            : ''
                                    }}
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="levels.length === 0">
                                <TableCell
                                    colspan="4"
                                    class="p-6 text-center text-muted-foreground"
                                >
                                    {{ t('inventory::inventory.stock.empty') }}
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
                                t(
                                    'inventory::inventory.stock.pagination.previous',
                                )
                            }}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="pagination.page >= pagination.last_page"
                            @click="applyFilters(pagination.page + 1)"
                        >
                            {{
                                t('inventory::inventory.stock.pagination.next')
                            }}
                        </Button>
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-3">
                <h2 class="text-sm font-medium">
                    {{ t('inventory::inventory.stock.movements.title') }}
                </h2>
                <div
                    class="overflow-hidden rounded-xl border bg-card shadow-card"
                >
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.created_at',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.product',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.quantity',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.reason',
                                        )
                                    }}
                                </TableHead>
                                <TableHead class="font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.note',
                                        )
                                    }}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="movement in movements"
                                :key="movement.id"
                            >
                                <TableCell class="text-muted-foreground">
                                    {{
                                        movement.created_at
                                            ? formatDateTime(
                                                  movement.created_at,
                                              )
                                            : ''
                                    }}
                                </TableCell>
                                <TableCell>
                                    <div class="font-medium">
                                        {{
                                            movement.name ?? movement.product_id
                                        }}
                                    </div>
                                    <div
                                        class="font-mono text-xs text-muted-foreground"
                                    >
                                        {{ movement.sku ?? '' }}
                                    </div>
                                </TableCell>
                                <TableCell
                                    class="text-right font-mono"
                                    :class="quantityClass(movement.quantity)"
                                >
                                    {{ formatQuantity(movement.quantity) }}
                                </TableCell>
                                <TableCell>{{
                                    movement.reason_label
                                }}</TableCell>
                                <TableCell class="text-muted-foreground">
                                    {{ movement.note ?? '' }}
                                    <div
                                        v-for="lot in movement.lots"
                                        :key="lot.lot_number"
                                        class="font-mono text-xs"
                                    >
                                        {{ lot.lot_number }}
                                        <template v-if="lot.expires_on">
                                            ({{ formatDate(lot.expires_on) }})
                                        </template>
                                        {{ formatQuantity(lot.quantity) }}
                                    </div>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="movements.length === 0">
                                <TableCell
                                    colspan="5"
                                    class="p-6 text-center text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'inventory::inventory.stock.empty_movements',
                                        )
                                    }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </div>
        </template>
    </div>
</template>
