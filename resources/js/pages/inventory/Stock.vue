<script setup lang="ts">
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
    created_at: string | null;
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
}>();

const { t, formatNumber, formatDateTime } = useI18n();

const page = usePage();
const locationError = computed(() => page.props.errors?.location ?? '');

const selectedLocation = ref<number | null>(props.location?.id ?? null);

watch(
    () => props.location,
    (value) => {
        selectedLocation.value = value?.id ?? null;
    },
);

const movementForm = useForm({
    product_sku: '',
    reason: props.reasons[0]?.value ?? 'receipt',
    quantity: '',
    note: '',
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
            movementForm.reset('product_sku', 'quantity', 'note');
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
                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full border-collapse text-sm">
                        <thead
                            class="bg-muted/40 text-left text-muted-foreground"
                        >
                            <tr>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.product',
                                        )
                                    }}
                                </th>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.sku',
                                        )
                                    }}
                                </th>
                                <th class="p-3 text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.quantity',
                                        )
                                    }}
                                </th>
                                <th class="p-3 text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.table.updated_at',
                                        )
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="level in levels"
                                :key="level.product_id"
                                class="border-t border-border"
                            >
                                <td class="p-3 font-medium">
                                    {{ level.name ?? level.product_id }}
                                </td>
                                <td class="p-3 font-mono text-xs">
                                    {{ level.sku ?? '' }}
                                </td>
                                <td class="p-3 text-right font-mono">
                                    {{ formatQuantity(level.quantity) }}
                                </td>
                                <td
                                    class="p-3 text-right text-muted-foreground"
                                >
                                    {{
                                        level.updated_at
                                            ? formatDateTime(level.updated_at)
                                            : ''
                                    }}
                                </td>
                            </tr>
                            <tr v-if="levels.length === 0">
                                <td
                                    colspan="4"
                                    class="p-6 text-center text-muted-foreground"
                                >
                                    {{ t('inventory::inventory.stock.empty') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-col gap-3">
                <h2 class="text-sm font-medium">
                    {{ t('inventory::inventory.stock.movements.title') }}
                </h2>
                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full border-collapse text-sm">
                        <thead
                            class="bg-muted/40 text-left text-muted-foreground"
                        >
                            <tr>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.created_at',
                                        )
                                    }}
                                </th>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.product',
                                        )
                                    }}
                                </th>
                                <th class="p-3 text-right font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.quantity',
                                        )
                                    }}
                                </th>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.reason',
                                        )
                                    }}
                                </th>
                                <th class="p-3 font-medium">
                                    {{
                                        t(
                                            'inventory::inventory.stock.movements.note',
                                        )
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="movement in movements"
                                :key="movement.id"
                                class="border-t border-border"
                            >
                                <td class="p-3 text-muted-foreground">
                                    {{
                                        movement.created_at
                                            ? formatDateTime(
                                                  movement.created_at,
                                              )
                                            : ''
                                    }}
                                </td>
                                <td class="p-3">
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
                                </td>
                                <td
                                    class="p-3 text-right font-mono"
                                    :class="quantityClass(movement.quantity)"
                                >
                                    {{ formatQuantity(movement.quantity) }}
                                </td>
                                <td class="p-3">{{ movement.reason_label }}</td>
                                <td class="p-3 text-muted-foreground">
                                    {{ movement.note ?? '' }}
                                </td>
                            </tr>
                            <tr v-if="movements.length === 0">
                                <td
                                    colspan="5"
                                    class="p-6 text-center text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'inventory::inventory.stock.empty_movements',
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>
</template>
