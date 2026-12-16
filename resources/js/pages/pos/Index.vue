<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Printer, ShoppingCart } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import BarcodeTill from '@/components/pos/BarcodeTill.vue';
import CustomerPicker from '@/components/pos/CustomerPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { playSaleSound } from '@/lib/saleSound';
import {
    help as posHelp,
    index as posIndex,
    store as storeSale,
} from '@/routes/pos';
import { index as closingsIndex } from '@/routes/pos/closings';
import { edit as posSettings } from '@/routes/pos/settings';
import { receipt as saleReceipt, show as saleShow } from '@/routes/pos/sales';

type LocationOption = {
    id: number;
    name: string;
    code: string;
};

type CustomerOption = {
    id: number;
    name: string;
    email: string | null;
};

type PaymentMethodOption = {
    value: string;
    label: string;
};

type VatRateOption = {
    value: string;
    rate_basis_points: number;
    treatment: string;
    label: string;
};

type SaleLine = {
    id: number;
    product_id: number | null;
    description: string;
    quantity: string;
    unit_price_net_formatted: string;
    vat_rate_bp: number;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
};

type Sale = {
    id: number;
    receipt_number: string | null;
    location_id: number;
    payment_method_label: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    change_total_formatted: string;
    returned_gross_total_formatted: string;
    has_returns: boolean;
    is_fully_returned: boolean;
    completed_at: string;
    completed_at_formatted: string;
    lines: SaleLine[];
};

const props = defineProps<{
    currency: string;
    locations: LocationOption[];
    sales: Sale[];
    customers: CustomerOption[];
    customer_query: string;
    payment_methods: PaymentMethodOption[];
    vat_rates: VatRateOption[];
    canSell: boolean;
    canManageReturns: boolean;
    canViewClosings: boolean;
    canUseManualLines: boolean;
    manualLineRequiresApproval: boolean;
    saleSoundEnabled: boolean;
    barcodeSaleEnabled: boolean;
    customerSearchEnabled: boolean;
    canManageSettings: boolean;
}>();

const { t, formatQuantity } = useI18n();

const customerQuery = ref(props.customer_query);
const manualSaleOpen = ref(false);

const createForm = useForm({
    location_id: props.locations[0]?.id ?? null,
    customer_id: null as number | null,
    payment_method: props.payment_methods[0]?.value ?? 'cash',
    cash_received: '',
    note: '',
    lines: [
        {
            product_sku: '',
            description: '',
            quantity: '1',
            unit_price: '0.00',
            vat_rate_code: props.vat_rates[0]?.value ?? 'standard',
            price_basis: 'net',
        },
    ],
});

const fieldError = (key: string): string | undefined =>
    (createForm.errors as unknown as Record<string, string | undefined>)[key];

const submitCustomerSearch = (): void => {
    router.get(
        posIndex.url({
            query:
                customerQuery.value === ''
                    ? {}
                    : { customer_q: customerQuery.value },
        }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const addLine = (): void => {
    createForm.lines.push({
        product_sku: '',
        description: '',
        quantity: '1',
        unit_price: '0.00',
        vat_rate_code: props.vat_rates[0]?.value ?? 'standard',
        price_basis: 'net',
    });
};

const removeLine = (index: number): void => {
    if (createForm.lines.length > 1) {
        createForm.lines.splice(index, 1);
    }
};

const hasBlockedManualLine = computed(
    (): boolean =>
        !props.canUseManualLines &&
        createForm.lines.some((line) => line.product_sku.trim() === ''),
);

const submit = (): void => {
    createForm.post(storeSale.url(), {
        preserveScroll: true,
        onSuccess: () => {
            if (props.saleSoundEnabled) {
                playSaleSound();
            }

            createForm.reset('customer_id', 'cash_received', 'note');
            createForm.lines = [
                {
                    product_sku: '',
                    description: '',
                    quantity: '1',
                    unit_price: '0.00',
                    vat_rate_code: props.vat_rates[0]?.value ?? 'standard',
                    price_basis: 'net',
                },
            ];
        },
    });
};
</script>

<template>
    <Head :title="t('pos::pos.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <Heading
            :title="t('pos::pos.title')"
            :description="t('pos::pos.description')"
        />

        <div class="flex flex-wrap items-center gap-4 text-sm">
            <Link
                v-if="canViewClosings"
                :href="closingsIndex.url()"
                class="text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.closings.nav') }}
            </Link>
            <Link
                v-if="canManageSettings"
                :href="posSettings.url()"
                class="text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.settings.nav') }}
            </Link>
            <Link
                :href="posHelp.url()"
                class="text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.help.nav') }}
            </Link>
        </div>

        <p
            v-if="locations.length === 0"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ t('pos::pos.no_locations') }}
        </p>

        <BarcodeTill
            v-if="barcodeSaleEnabled && canSell && locations.length > 0"
            :locations="locations"
            :customers="customers"
            :customer-query="customer_query"
            :customer-search-enabled="customerSearchEnabled"
            :payment-methods="payment_methods"
            :vat-rates="vat_rates"
            :currency="currency"
            :sale-sound-enabled="saleSoundEnabled"
        />

        <div
            v-if="
                barcodeSaleEnabled &&
                canSell &&
                canUseManualLines &&
                locations.length > 0
            "
        >
            <Button
                type="button"
                variant="outline"
                :aria-expanded="manualSaleOpen"
                data-test="manual-sale-toggle"
                @click="manualSaleOpen = !manualSaleOpen"
            >
                {{ t('pos::pos.till.manual_sale') }}
            </Button>
        </div>

        <form
            v-if="
                canSell &&
                locations.length > 0 &&
                (!barcodeSaleEnabled || (canUseManualLines && manualSaleOpen))
            "
            class="flex flex-col gap-6 rounded-lg border border-border p-4"
            @submit.prevent="submit"
        >
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-2">
                    <Label for="sale-location">{{
                        t('pos::pos.form.location')
                    }}</Label>
                    <select
                        id="sale-location"
                        v-model="createForm.location_id"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }} ({{ location.code }})
                        </option>
                    </select>
                    <InputError :message="createForm.errors.location_id" />
                </div>

                <div class="grid gap-2">
                    <Label for="sale-payment">{{
                        t('pos::pos.form.payment_method')
                    }}</Label>
                    <select
                        id="sale-payment"
                        v-model="createForm.payment_method"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="method in payment_methods"
                            :key="method.value"
                            :value="method.value"
                        >
                            {{ method.label }}
                        </option>
                    </select>
                    <InputError :message="createForm.errors.payment_method" />
                </div>

                <div
                    v-if="createForm.payment_method === 'cash'"
                    class="grid gap-2"
                >
                    <Label for="sale-cash">{{
                        t('pos::pos.form.cash_received')
                    }}</Label>
                    <Input
                        id="sale-cash"
                        v-model="createForm.cash_received"
                        inputmode="decimal"
                        :placeholder="'0.00 ' + currency"
                    />
                    <InputError :message="createForm.errors.cash_received" />
                </div>
            </div>

            <div v-if="customerSearchEnabled" class="grid gap-2">
                <Label for="sale-customer-search">{{
                    t('pos::pos.form.customer')
                }}</Label>
                <CustomerPicker
                    v-model="createForm.customer_id"
                    input-id="sale-customer-search"
                />
                <InputError :message="createForm.errors.customer_id" />
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="sale-customer-search">{{
                        t('pos::pos.form.customer')
                    }}</Label>
                    <div class="flex gap-2">
                        <Input
                            id="sale-customer-search"
                            v-model="customerQuery"
                            :placeholder="t('pos::pos.form.customer_search')"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            @click="submitCustomerSearch"
                        >
                            {{ t('pos::pos.form.search') }}
                        </Button>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="sale-customer">{{
                        t('pos::pos.form.customer')
                    }}</Label>
                    <select
                        id="sale-customer"
                        v-model="createForm.customer_id"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option :value="null">
                            {{ t('pos::pos.form.customer_none') }}
                        </option>
                        <option
                            v-for="customer in customers"
                            :key="customer.id"
                            :value="customer.id"
                        >
                            {{ customer.name
                            }}{{ customer.email ? ' — ' + customer.email : '' }}
                        </option>
                    </select>
                    <InputError :message="createForm.errors.customer_id" />
                </div>
            </div>

            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{ t('pos::pos.form.lines') }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addLine"
                    >
                        {{ t('pos::pos.form.add_line') }}
                    </Button>
                </div>

                <div
                    v-for="(line, index) in createForm.lines"
                    :key="index"
                    class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'line-sku-' + index">{{
                            t('pos::pos.form.product_sku')
                        }}</Label>
                        <Input
                            :id="'line-sku-' + index"
                            v-model="line.product_sku"
                            :placeholder="
                                t('pos::pos.form.product_sku_placeholder')
                            "
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.product_sku')
                            "
                        />
                    </div>

                    <div class="grid gap-1 sm:col-span-3">
                        <Label :for="'line-description-' + index">{{
                            t('pos::pos.form.description')
                        }}</Label>
                        <Input
                            :id="'line-description-' + index"
                            v-model="line.description"
                            :placeholder="
                                t('pos::pos.form.description_placeholder')
                            "
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.description')
                            "
                        />
                    </div>

                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'line-quantity-' + index">{{
                            t('pos::pos.form.quantity')
                        }}</Label>
                        <Input
                            :id="'line-quantity-' + index"
                            v-model="line.quantity"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.quantity')
                            "
                        />
                    </div>

                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'line-price-' + index">{{
                            line.price_basis === 'gross'
                                ? t('pos::pos.form.unit_price_gross')
                                : t('pos::pos.form.unit_price')
                        }}</Label>
                        <Input
                            :id="'line-price-' + index"
                            v-model="line.unit_price"
                            inputmode="decimal"
                        />
                        <select
                            :id="'line-price-basis-' + index"
                            v-model="line.price_basis"
                            :aria-label="t('pos::pos.form.price_basis')"
                            class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        >
                            <option value="net">
                                {{ t('pos::pos.form.price_basis_net') }}
                            </option>
                            <option value="gross">
                                {{ t('pos::pos.form.price_basis_gross') }}
                            </option>
                        </select>
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.unit_price')
                            "
                        />
                    </div>

                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'line-vat-' + index">{{
                            t('pos::pos.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'line-vat-' + index"
                            v-model="line.vat_rate_code"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="rate in vat_rates"
                                :key="rate.value"
                                :value="rate.value"
                            >
                                {{ rate.label }}
                            </option>
                        </select>
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.vat_rate_code')
                            "
                        />
                    </div>

                    <div class="flex items-end justify-end sm:col-span-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="createForm.lines.length === 1"
                            @click="removeLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </div>
                <p
                    v-if="
                        createForm.lines.some(
                            (line) => line.product_sku.trim() === '',
                        )
                    "
                    class="text-xs text-muted-foreground"
                >
                    {{ t('pos::pos.form.manual_line_hint') }}
                </p>
                <p
                    v-if="hasBlockedManualLine"
                    class="rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900"
                >
                    {{
                        manualLineRequiresApproval
                            ? t('pos::pos.form.manual_line_needs_approval')
                            : t('pos::pos.form.manual_line_forbidden')
                    }}
                </p>
                <InputError :message="createForm.errors.lines" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="sale-note">{{ t('pos::pos.form.note') }}</Label>
                    <Input
                        id="sale-note"
                        v-model="createForm.note"
                        :placeholder="t('pos::pos.form.note_placeholder')"
                    />
                    <InputError :message="createForm.errors.note" />
                </div>
                <div class="flex items-end justify-end">
                    <Button
                        type="submit"
                        :disabled="
                            createForm.processing || hasBlockedManualLine
                        "
                    >
                        <Spinner v-if="createForm.processing" />
                        <ShoppingCart class="size-4" />
                        {{ t('pos::pos.form.sell') }}
                    </Button>
                </div>
            </div>
            <InputError :message="fieldError('sale')" />
        </form>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.recent') }}
            </h2>

            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">#</th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.totals.gross') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.form.payment_method') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.form.lines') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.receipt.date') }}
                            </th>
                            <th scope="col" class="p-3 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="sale in sales"
                            :key="sale.id"
                            class="border-t border-border align-top"
                        >
                            <td class="p-3 font-mono text-xs">
                                {{ sale.receipt_number ?? sale.id }}
                            </td>
                            <td class="p-3">
                                <div class="font-medium">
                                    {{ sale.gross_total_formatted }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ t('pos::pos.totals.net') }}:
                                    {{ sale.net_total_formatted }} ·
                                    {{ t('pos::pos.totals.vat') }}:
                                    {{ sale.vat_total_formatted }}
                                </div>
                                <div
                                    v-if="sale.has_returns"
                                    class="mt-1 text-xs font-medium text-amber-700"
                                >
                                    {{ t('pos::pos.totals.returned') }}:
                                    {{ sale.returned_gross_total_formatted }}
                                </div>
                            </td>
                            <td class="p-3">
                                {{ sale.payment_method_label }}
                                <div
                                    v-if="sale.change_total_formatted !== '0'"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ t('pos::pos.totals.change') }}:
                                    {{ sale.change_total_formatted }}
                                </div>
                            </td>
                            <td class="p-3">
                                <div
                                    v-for="line in sale.lines"
                                    :key="line.id"
                                    class="text-xs"
                                >
                                    {{ formatQuantity(line.quantity) }} ×
                                    {{ line.description }} —
                                    {{ line.gross_total_formatted }}
                                </div>
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ sale.completed_at_formatted }}
                            </td>
                            <td class="p-3">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <Link
                                        :href="saleReceipt.url(sale.id)"
                                        class="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        <Printer class="size-3.5" />
                                        {{
                                            t('pos::pos.actions.print_receipt')
                                        }}
                                    </Link>
                                    <Link
                                        :href="saleShow.url(sale.id)"
                                        class="inline-flex items-center rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        {{ t('pos::pos.actions.details') }}
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="sales.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('pos::pos.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
