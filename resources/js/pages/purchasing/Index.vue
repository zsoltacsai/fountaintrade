<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AddressFields from '@/components/AddressFields.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDefaultCountry } from '@/composables/useDefaultCountry';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type Supplier = {
    id: number;
    name: string;
    tax_number: string | null;
    email: string | null;
    phone: string | null;
    country_code: string | null;
    postal_code: string | null;
    city: string | null;
    address_line: string | null;
    notes: string | null;
    active: boolean;
};

type LocationOption = {
    id: number;
    name: string;
    code: string;
};

type ReceiptLine = {
    id: number;
    product_id: number;
    description: string;
    quantity: string;
    unit_cost_net_formatted: string;
    vat_rate_bp: number;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
};

type Receipt = {
    id: number;
    supplier_id: number | null;
    supplier_name: string | null;
    location_id: number;
    currency: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    note: string | null;
    received_at: string;
    reversed_at: string | null;
    lines: ReceiptLine[];
};

const props = defineProps<{
    currency: string;
    suppliers: Supplier[];
    receipts: Receipt[];
    locations: LocationOption[];
    canManage: boolean;
    canReverse: boolean;
}>();

const { t, formatQuantity } = useI18n();
const { isActive } = useFeatures();
const defaultCountry = useDefaultCountry();

const editingSupplierId = ref<number | null>(null);

const supplierForm = useForm({
    name: '',
    tax_number: '',
    email: '',
    phone: '',
    country_code: defaultCountry.value ?? '',
    postal_code: '',
    city: '',
    address_line: '',
    notes: '',
    active: true,
});

const editSupplierForm = useForm({
    name: '',
    tax_number: '',
    email: '',
    phone: '',
    country_code: '',
    postal_code: '',
    city: '',
    address_line: '',
    notes: '',
    active: true,
});

const addressLabels = computed(() => ({
    country: t('purchasing::purchasing.form.country'),
    postalCode: t('purchasing::purchasing.form.postal_code'),
    city: t('purchasing::purchasing.form.city'),
    addressLine: t('purchasing::purchasing.form.address_line'),
}));

const supplierCountry = computed({
    get: (): string | null =>
        supplierForm.country_code === '' ? null : supplierForm.country_code,
    set: (value: string | null) => {
        supplierForm.country_code = value ?? '';
    },
});

const editSupplierCountry = computed({
    get: (): string | null =>
        editSupplierForm.country_code === ''
            ? null
            : editSupplierForm.country_code,
    set: (value: string | null) => {
        editSupplierForm.country_code = value ?? '';
    },
});

const newReceiptKey = (): string =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : Date.now().toString(36) + Math.random().toString(36).slice(2, 12);

const receiptForm = useForm({
    idempotency_key: newReceiptKey(),
    supplier_id: null as number | null,
    location_id: props.locations[0]?.id ?? null,
    note: '',
    lines: [
        {
            product_sku: '',
            quantity: '1',
            unit_cost: '0.00',
            vat_rate_bp: 2700,
        },
    ],
});

const reversingReceipt = ref<Receipt | null>(null);

const reverseForm = useForm({ reason: '' });

const startReverse = (receipt: Receipt): void => {
    reverseForm.reset();
    reverseForm.clearErrors();
    reversingReceipt.value = receipt;
};

const stopReverse = (): void => {
    reversingReceipt.value = null;
    reverseForm.reset();
    reverseForm.clearErrors();
};

const reverseError = (key: string): string | undefined =>
    (reverseForm.errors as unknown as Record<string, string | undefined>)[key];

const reversedLabel = (receipt: Receipt): string =>
    t('purchasing::purchasing.reversed') + ' · ' + receipt.reversed_at;

const submitReverse = (): void => {
    const receipt = reversingReceipt.value;

    if (receipt === null) {
        return;
    }

    reverseForm.post('/app/purchasing/receipts/' + receipt.id + '/reverse', {
        preserveScroll: true,
        onSuccess: () => stopReverse(),
    });
};

const fieldError = (key: string): string | undefined =>
    (receiptForm.errors as unknown as Record<string, string | undefined>)[key];

const submitSupplier = (): void => {
    supplierForm.post('/app/purchasing/suppliers', {
        preserveScroll: true,
        onSuccess: () => supplierForm.reset(),
    });
};

const startEditSupplier = (supplier: Supplier): void => {
    editingSupplierId.value = supplier.id;
    editSupplierForm.clearErrors();
    editSupplierForm.name = supplier.name;
    editSupplierForm.tax_number = supplier.tax_number ?? '';
    editSupplierForm.email = supplier.email ?? '';
    editSupplierForm.phone = supplier.phone ?? '';
    editSupplierForm.country_code = supplier.country_code ?? '';
    editSupplierForm.postal_code = supplier.postal_code ?? '';
    editSupplierForm.city = supplier.city ?? '';
    editSupplierForm.address_line = supplier.address_line ?? '';
    editSupplierForm.notes = supplier.notes ?? '';
    editSupplierForm.active = supplier.active;
};

const cancelEditSupplier = (): void => {
    editingSupplierId.value = null;
    editSupplierForm.clearErrors();
};

const submitEditSupplier = (): void => {
    if (editingSupplierId.value === null) {
        return;
    }

    editSupplierForm.put(
        '/app/purchasing/suppliers/' + editingSupplierId.value,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingSupplierId.value = null;
            },
        },
    );
};

const removeSupplier = (supplier: Supplier): void => {
    if (
        !window.confirm(
            t('purchasing::purchasing.delete_confirm', { name: supplier.name }),
        )
    ) {
        return;
    }

    router.delete('/app/purchasing/suppliers/' + supplier.id, {
        preserveScroll: true,
    });
};

const addLine = (): void => {
    receiptForm.lines.push({
        product_sku: '',
        quantity: '1',
        unit_cost: '0.00',
        vat_rate_bp: 2700,
    });
};

const removeLine = (index: number): void => {
    if (receiptForm.lines.length > 1) {
        receiptForm.lines.splice(index, 1);
    }
};

const submitReceipt = (): void => {
    receiptForm.post('/app/purchasing/receipts', {
        preserveScroll: true,
        onSuccess: () => {
            receiptForm.reset('supplier_id', 'note');
            receiptForm.idempotency_key = newReceiptKey();
            receiptForm.lines = [
                {
                    product_sku: '',
                    quantity: '1',
                    unit_cost: '0.00',
                    vat_rate_bp: 2700,
                },
            ];
        },
    });
};
</script>

<template>
    <Head :title="t('purchasing::purchasing.title')" />

    <PageContainer>
        <Heading
            :title="t('purchasing::purchasing.title')"
            :description="t('purchasing::purchasing.description')"
        />

        <div class="flex flex-wrap gap-4">
            <a
                v-if="isActive('purchasing.orders')"
                href="/app/purchasing/orders"
                class="w-fit text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('purchasing::purchasing.orders.nav') }}
            </a>
            <a
                href="/app/purchasing/help"
                class="w-fit text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('purchasing::purchasing.help.nav') }}
            </a>
        </div>

        <PageSection
            as="form"
            v-if="canManage && editingSupplierId === null"
            class="grid gap-4 sm:grid-cols-3"
            @submit.prevent="submitSupplier"
        >
            <div class="grid gap-2">
                <Label for="supplier-name">{{
                    t('purchasing::purchasing.form.supplier_name')
                }}</Label>
                <Input
                    id="supplier-name"
                    v-model="supplierForm.name"
                    required
                    :placeholder="
                        t(
                            'purchasing::purchasing.form.supplier_name_placeholder',
                        )
                    "
                />
                <InputError :message="supplierForm.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="supplier-tax">{{
                    t('purchasing::purchasing.form.tax_number')
                }}</Label>
                <Input
                    id="supplier-tax"
                    v-model="supplierForm.tax_number"
                    :placeholder="
                        t('purchasing::purchasing.form.tax_number_placeholder')
                    "
                />
                <InputError :message="supplierForm.errors.tax_number" />
            </div>
            <div class="grid gap-2">
                <Label for="supplier-email">{{
                    t('purchasing::purchasing.form.email')
                }}</Label>
                <Input
                    id="supplier-email"
                    v-model="supplierForm.email"
                    type="email"
                />
                <InputError :message="supplierForm.errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="supplier-phone">{{
                    t('purchasing::purchasing.form.phone')
                }}</Label>
                <Input id="supplier-phone" v-model="supplierForm.phone" />
                <InputError :message="supplierForm.errors.phone" />
            </div>
            <AddressFields
                id-prefix="supplier"
                v-model:country="supplierCountry"
                v-model:postal-code="supplierForm.postal_code"
                v-model:city="supplierForm.city"
                v-model:address-line="supplierForm.address_line"
                :labels="addressLabels"
                :errors="{
                    country: supplierForm.errors.country_code,
                    postalCode: supplierForm.errors.postal_code,
                    city: supplierForm.errors.city,
                    addressLine: supplierForm.errors.address_line,
                }"
            />
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="supplierForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('purchasing::purchasing.form.active') }}
            </label>
            <div class="flex items-end justify-end sm:col-span-3">
                <Button type="submit" :disabled="supplierForm.processing">
                    <Spinner v-if="supplierForm.processing" />
                    {{ t('purchasing::purchasing.form.create_supplier') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canManage && editingSupplierId !== null"
            class="grid gap-4 sm:grid-cols-3"
            @submit.prevent="submitEditSupplier"
        >
            <div class="grid gap-2">
                <Label for="edit-supplier-name">{{
                    t('purchasing::purchasing.form.supplier_name')
                }}</Label>
                <Input
                    id="edit-supplier-name"
                    v-model="editSupplierForm.name"
                    required
                />
                <InputError :message="editSupplierForm.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-supplier-tax">{{
                    t('purchasing::purchasing.form.tax_number')
                }}</Label>
                <Input
                    id="edit-supplier-tax"
                    v-model="editSupplierForm.tax_number"
                />
                <InputError :message="editSupplierForm.errors.tax_number" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-supplier-email">{{
                    t('purchasing::purchasing.form.email')
                }}</Label>
                <Input
                    id="edit-supplier-email"
                    v-model="editSupplierForm.email"
                    type="email"
                />
                <InputError :message="editSupplierForm.errors.email" />
            </div>
            <AddressFields
                id-prefix="edit-supplier"
                v-model:country="editSupplierCountry"
                v-model:postal-code="editSupplierForm.postal_code"
                v-model:city="editSupplierForm.city"
                v-model:address-line="editSupplierForm.address_line"
                :labels="addressLabels"
                :errors="{
                    country: editSupplierForm.errors.country_code,
                    postalCode: editSupplierForm.errors.postal_code,
                    city: editSupplierForm.errors.city,
                    addressLine: editSupplierForm.errors.address_line,
                }"
            />
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editSupplierForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('purchasing::purchasing.form.active') }}
            </label>
            <div class="flex items-end justify-end gap-2 sm:col-span-3">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editSupplierForm.processing"
                    @click="cancelEditSupplier"
                >
                    {{ t('purchasing::purchasing.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editSupplierForm.processing">
                    <Spinner v-if="editSupplierForm.processing" />
                    {{ t('purchasing::purchasing.form.update_supplier') }}
                </Button>
            </div>
        </PageSection>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('purchasing::purchasing.suppliers') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.form.supplier_name',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t('purchasing::purchasing.form.tax_number')
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('purchasing::purchasing.form.email') }}
                            </TableHead>
                            <TableHead
                                class="text-right font-medium"
                            ></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="supplier in suppliers"
                            :key="supplier.id"
                        >
                            <TableCell>
                                <div class="font-medium">
                                    {{ supplier.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ supplier.city ?? '' }}
                                </div>
                            </TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ supplier.tax_number ?? '' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ supplier.email ?? '' }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div
                                    v-if="canManage"
                                    class="flex justify-end gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEditSupplier(supplier)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.form.edit',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeSupplier(supplier)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.form.delete',
                                            )
                                        }}
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="suppliers.length === 0">
                            <TableCell
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{
                                    t('purchasing::purchasing.empty_suppliers')
                                }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>

        <p
            v-if="canManage && locations.length === 0"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ t('purchasing::purchasing.no_locations') }}
        </p>

        <PageSection
            as="form"
            v-if="canManage && locations.length > 0"
            class="flex flex-col gap-4"
            @submit.prevent="submitReceipt"
        >
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-2">
                    <Label for="receipt-location">{{
                        t('purchasing::purchasing.form.location')
                    }}</Label>
                    <NativeSelect
                        id="receipt-location"
                        v-model="receiptForm.location_id"
                    >
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }} ({{ location.code }})
                        </option>
                    </NativeSelect>
                    <InputError :message="receiptForm.errors.location_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-supplier">{{
                        t('purchasing::purchasing.form.supplier')
                    }}</Label>
                    <NativeSelect
                        id="receipt-supplier"
                        v-model="receiptForm.supplier_id"
                    >
                        <option :value="null">
                            {{ t('purchasing::purchasing.form.supplier_none') }}
                        </option>
                        <option
                            v-for="supplier in suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </NativeSelect>
                    <InputError :message="receiptForm.errors.supplier_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-note">{{
                        t('purchasing::purchasing.form.note')
                    }}</Label>
                    <Input id="receipt-note" v-model="receiptForm.note" />
                    <InputError :message="receiptForm.errors.note" />
                </div>
            </div>

            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{ t('purchasing::purchasing.form.receipt_lines') }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addLine"
                    >
                        {{ t('purchasing::purchasing.form.add_line') }}
                    </Button>
                </div>

                <PageSection
                    as="div"
                    v-for="(line, index) in receiptForm.lines"
                    :key="index"
                    class="grid gap-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-4">
                        <Label :for="'receipt-line-sku-' + index">{{
                            t('purchasing::purchasing.form.product_sku')
                        }}</Label>
                        <Input
                            :id="'receipt-line-sku-' + index"
                            v-model="line.product_sku"
                            :placeholder="
                                t(
                                    'purchasing::purchasing.form.product_sku_placeholder',
                                )
                            "
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.product_sku')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'receipt-line-qty-' + index">{{
                            t('purchasing::purchasing.form.quantity')
                        }}</Label>
                        <Input
                            :id="'receipt-line-qty-' + index"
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
                        <Label :for="'receipt-line-cost-' + index">{{
                            t('purchasing::purchasing.form.unit_cost')
                        }}</Label>
                        <Input
                            :id="'receipt-line-cost-' + index"
                            v-model="line.unit_cost"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.unit_cost')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'receipt-line-vat-' + index">{{
                            t('purchasing::purchasing.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'receipt-line-vat-' + index"
                            v-model.number="line.vat_rate_bp"
                            class="h-10 rounded-lg border border-input bg-card px-3 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                        >
                            <option :value="2700">27%</option>
                            <option :value="1800">18%</option>
                            <option :value="500">5%</option>
                            <option :value="0">0%</option>
                        </select>
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.vat_rate_bp')
                            "
                        />
                    </div>
                    <div class="flex items-end justify-end sm:col-span-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="receiptForm.lines.length === 1"
                            @click="removeLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </PageSection>
                <InputError :message="receiptForm.errors.lines" />
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="receiptForm.processing">
                    <Spinner v-if="receiptForm.processing" />
                    {{ t('purchasing::purchasing.form.record_receipt') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canReverse && reversingReceipt !== null"
            class="flex flex-col gap-4"
            @submit.prevent="submitReverse"
        >
            <h2 class="text-section-title">
                {{
                    t('purchasing::purchasing.reverse_title', {
                        id: reversingReceipt.id,
                    })
                }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('purchasing::purchasing.reverse_hint') }}
            </p>
            <div class="grid gap-2">
                <Label for="reverse-reason">{{
                    t('purchasing::purchasing.reverse_reason')
                }}</Label>
                <Input id="reverse-reason" v-model="reverseForm.reason" />
                <InputError :message="reverseForm.errors.reason" />
                <InputError :message="reverseError('receipt')" />
            </div>
            <div class="flex gap-2">
                <Button type="submit" :disabled="reverseForm.processing">
                    <Spinner v-if="reverseForm.processing" />
                    {{ t('purchasing::purchasing.reverse_submit') }}
                </Button>
                <Button type="button" variant="ghost" @click="stopReverse">
                    {{ t('purchasing::purchasing.orders.receive.cancel') }}
                </Button>
            </div>
        </PageSection>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('purchasing::purchasing.receipts') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">#</TableHead>
                            <TableHead class="font-medium">
                                {{ t('purchasing::purchasing.form.supplier') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('purchasing::purchasing.totals.gross') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.form.receipt_lines',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="receipt in receipts"
                            :key="receipt.id"
                            class="align-top"
                        >
                            <TableCell class="font-mono text-xs">
                                {{ receipt.id }}
                            </TableCell>
                            <TableCell>
                                {{ receipt.supplier_name ?? '–' }}
                                <div class="text-xs text-muted-foreground">
                                    {{ receipt.received_at }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div class="font-medium">
                                    {{ receipt.gross_total_formatted }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        t('purchasing::purchasing.totals.net')
                                    }}: {{ receipt.net_total_formatted }} ·
                                    {{
                                        t('purchasing::purchasing.totals.vat')
                                    }}:
                                    {{ receipt.vat_total_formatted }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div
                                    v-for="line in receipt.lines"
                                    :key="line.id"
                                    class="text-xs"
                                >
                                    {{ formatQuantity(line.quantity) }} ×
                                    {{ line.description }} —
                                    {{ line.gross_total_formatted }}
                                </div>
                                <div class="mt-2 flex justify-end">
                                    <span
                                        v-if="receipt.reversed_at"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ reversedLabel(receipt) }}
                                    </span>
                                    <Button
                                        v-else-if="canReverse"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startReverse(receipt)"
                                    >
                                        {{
                                            t('purchasing::purchasing.reverse')
                                        }}
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="receipts.length === 0">
                            <TableCell
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('purchasing::purchasing.empty_receipts') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>
    </PageContainer>
</template>
