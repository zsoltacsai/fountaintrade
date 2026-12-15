<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    index as lowStockIndex,
    update as updateThreshold,
} from '@/routes/inventory/low-stock';

type LocationOption = {
    id: number;
    name: string;
};

type LowStockRow = {
    product_id: number;
    sku: string | null;
    name: string | null;
    quantity: string;
    min_quantity: string;
    shortage: string;
    average_daily_outflow: string | null;
    days_of_cover: number | null;
};

const props = defineProps<{
    locations: LocationOption[];
    location: LocationOption | null;
    items: LowStockRow[];
    canManage: boolean;
}>();

const { t, formatNumber } = useI18n();

const page = usePage();
const locationError = computed(() => page.props.errors?.location ?? '');

const thresholdForm = useForm({
    product_sku: '',
    min_quantity: '',
});

const changeLocation = (event: Event): void => {
    const value = Number((event.target as HTMLSelectElement).value);

    if (!Number.isFinite(value) || value <= 0) {
        return;
    }

    router.get(
        lowStockIndex.url({ query: { location: value } }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const submitThreshold = (): void => {
    if (props.location === null) {
        return;
    }

    thresholdForm.put(updateThreshold.url(props.location.id), {
        preserveScroll: true,
        onSuccess: () => {
            thresholdForm.reset();
        },
    });
};

const formatQuantity = (quantity: string): string =>
    formatNumber(quantity, { maximumFractionDigits: 3 });
</script>

<template>
    <Head :title="t('inventory::inventory.low_stock.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('inventory::inventory.low_stock.title')"
            :description="t('inventory::inventory.low_stock.description')"
        />

        <div
            v-if="locations.length === 0"
            class="rounded-lg border border-dashed border-border p-6 text-sm text-muted-foreground"
        >
            {{ t('inventory::inventory.stock.no_active_locations') }}
        </div>

        <template v-else>
            <div class="grid gap-2">
                <Label for="low-stock-location">{{
                    t('inventory::inventory.stock.location')
                }}</Label>
                <select
                    id="low-stock-location"
                    :value="location?.id ?? ''"
                    class="h-9 w-64 rounded-md border border-input bg-background px-3 text-sm"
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

            <form
                v-if="canManage && location !== null"
                class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
                @submit.prevent="submitThreshold"
            >
                <div class="sm:col-span-2">
                    <h2 class="text-sm font-medium">
                        {{ t('inventory::inventory.low_stock.form.title') }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ t('inventory::inventory.low_stock.form.help') }}
                    </p>
                    <InputError class="mt-1" :message="locationError" />
                </div>
                <div class="grid gap-2">
                    <Label for="threshold-product-sku">{{
                        t('inventory::inventory.stock.form.product_sku')
                    }}</Label>
                    <Input
                        id="threshold-product-sku"
                        v-model="thresholdForm.product_sku"
                        required
                    />
                    <InputError :message="thresholdForm.errors.product_sku" />
                </div>
                <div class="grid gap-2">
                    <Label for="threshold-min-quantity">{{
                        t('inventory::inventory.low_stock.form.min_quantity')
                    }}</Label>
                    <Input
                        id="threshold-min-quantity"
                        v-model="thresholdForm.min_quantity"
                        inputmode="decimal"
                    />
                    <InputError :message="thresholdForm.errors.min_quantity" />
                </div>
                <div class="sm:col-span-2">
                    <Button type="submit" :disabled="thresholdForm.processing">
                        <Spinner v-if="thresholdForm.processing" />
                        {{ t('inventory::inventory.low_stock.form.submit') }}
                    </Button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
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
                                {{ t('inventory::inventory.stock.table.sku') }}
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
                                        'inventory::inventory.low_stock.table.minimum',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right font-medium">
                                {{
                                    t(
                                        'inventory::inventory.low_stock.table.shortage',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right font-medium">
                                {{
                                    t(
                                        'inventory::inventory.low_stock.table.days_of_cover',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in items" :key="row.product_id">
                            <TableCell>
                                {{ row.name ?? `#${row.product_id}` }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ row.sku ?? '-' }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ formatQuantity(row.quantity) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ formatQuantity(row.min_quantity) }}
                            </TableCell>
                            <TableCell
                                class="text-right text-amber-600 tabular-nums"
                            >
                                {{ formatQuantity(row.shortage) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{
                                    row.days_of_cover === null
                                        ? '-'
                                        : formatNumber(row.days_of_cover, {
                                              maximumFractionDigits: 1,
                                          })
                                }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="items.length === 0">
                            <TableCell
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('inventory::inventory.low_stock.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </template>
    </div>
</template>
