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
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';

type OrderLine = {
    id: number;
    product_id: number;
    description: string;
    quantity: string;
    received_quantity: string;
    remaining_quantity: string;
    product_sku: string | null;
    unit_cost: string;
    unit_cost_net_formatted: string;
    vat_rate_bp: number;
    gross_total_formatted: string;
};

type Order = {
    id: number;
    number: number;
    status: string;
    supplier_id: number | null;
    supplier_name: string | null;
    location_id: number;
    net_total_formatted: string;
    gross_total_formatted: string;
    expected_on: string | null;
    note: string | null;
    editable: boolean;
    can_place: boolean;
    can_cancel: boolean;
    can_close_short: boolean;
    can_receive: boolean;
    close_reason: string | null;
    lines: OrderLine[];
};

type SupplierOption = { id: number; name: string };
type LocationOption = { id: number; name: string; code: string };

type FormLine = {
    product_sku: string;
    quantity: string;
    unit_cost: string;
    vat_rate_bp: number;
};

type ReceiveLine = {
    order_line_id: number;
    label: string;
    ordered: string;
    received: string;
    remaining: string;
    quantity: string;
};

type LastPrice = {
    unit_cost: string;
    unit_cost_net_formatted: string;
    vat_rate_bp: number;
    supplier_name: string | null;
    received_at: string;
    same_supplier: boolean;
};

const props = defineProps<{
    currency: string;
    status: string | null;
    orders: Order[];
    pagination: { current_page: number; last_page: number; total: number };
    suppliers: SupplierOption[];
    locations: LocationOption[];
    canManage: boolean;
    canCloseOrders: boolean;
}>();

const { t, formatQuantity } = useI18n();

const statuses = [
    'draft',
    'ordered',
    'partially_received',
    'received',
    'cancelled',
    'closed_short',
];

const blankLine = (): FormLine => ({
    product_sku: '',
    quantity: '1',
    unit_cost: '0.00',
    vat_rate_bp: 2700,
});

const editingId = ref<number | null>(null);
const editingNumber = ref<number | null>(null);

const orderForm = useForm({
    supplier_id: (props.suppliers[0]?.id ?? null) as number | null,
    location_id: (props.locations[0]?.id ?? null) as number | null,
    expected_on: '',
    note: '',
    lines: [blankLine()],
});

const fieldError = (key: string): string | undefined =>
    (orderForm.errors as unknown as Record<string, string | undefined>)[key];

const statusLabel = (status: string): string =>
    ({
        draft: t('purchasing::purchasing.orders.status.draft'),
        ordered: t('purchasing::purchasing.orders.status.ordered'),
        partially_received: t(
            'purchasing::purchasing.orders.status.partially_received',
        ),
        received: t('purchasing::purchasing.orders.status.received'),
        cancelled: t('purchasing::purchasing.orders.status.cancelled'),
        closed_short: t('purchasing::purchasing.orders.status.closed_short'),
    })[status] ?? status;

const priceHints = ref<Record<number, LastPrice>>({});

const suggestPrice = async (index: number): Promise<void> => {
    const line = orderForm.lines[index];
    const sku = line?.product_sku.trim() ?? '';

    if (line === undefined || sku === '') {
        delete priceHints.value[index];

        return;
    }

    const query = new URLSearchParams({ sku });

    if (orderForm.supplier_id !== null) {
        query.set('supplier_id', String(orderForm.supplier_id));
    }

    try {
        const response = await fetch(
            '/app/purchasing/orders/last-price?' + query.toString(),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            return;
        }

        const body = (await response.json()) as {
            last_price: LastPrice | null;
        };
        const current = orderForm.lines[index];

        if (current === undefined || current.product_sku.trim() !== sku) {
            return;
        }

        if (body.last_price === null) {
            delete priceHints.value[index];

            return;
        }

        priceHints.value[index] = body.last_price;

        if (current.unit_cost === '' || current.unit_cost === '0.00') {
            current.unit_cost = body.last_price.unit_cost;
            current.vat_rate_bp = body.last_price.vat_rate_bp;
        }
    } catch {
        delete priceHints.value[index];
    }
};

const useLastPrice = (index: number): void => {
    const hint = priceHints.value[index];
    const line = orderForm.lines[index];

    if (hint !== undefined && line !== undefined) {
        line.unit_cost = hint.unit_cost;
        line.vat_rate_bp = hint.vat_rate_bp;
    }
};

const hintText = (hint: LastPrice): string =>
    hint.same_supplier
        ? t('purchasing::purchasing.orders.form.last_cost_supplier', {
              cost: hint.unit_cost_net_formatted,
              date: hint.received_at.slice(0, 10),
          })
        : t('purchasing::purchasing.orders.form.last_cost_other', {
              cost: hint.unit_cost_net_formatted,
              supplier: hint.supplier_name ?? '–',
              date: hint.received_at.slice(0, 10),
          });

const resetForm = (): void => {
    priceHints.value = {};
    editingId.value = null;
    editingNumber.value = null;
    orderForm.reset();
    orderForm.clearErrors();
    orderForm.lines = [blankLine()];
};

const startEdit = (order: Order): void => {
    priceHints.value = {};
    editingId.value = order.id;
    editingNumber.value = order.number;
    orderForm.clearErrors();
    orderForm.supplier_id = order.supplier_id;
    orderForm.location_id = order.location_id;
    orderForm.expected_on = order.expected_on ?? '';
    orderForm.note = order.note ?? '';
    orderForm.lines = order.lines.map((line) => ({
        product_sku: line.product_sku ?? '',
        quantity: line.quantity,
        unit_cost: line.unit_cost,
        vat_rate_bp: line.vat_rate_bp,
    }));
};

const addLine = (): void => {
    orderForm.lines.push(blankLine());
};

const removeLine = (index: number): void => {
    if (orderForm.lines.length > 1) {
        orderForm.lines.splice(index, 1);
        priceHints.value = {};
    }
};

const receivingOrder = ref<Order | null>(null);

const receiveForm = useForm({
    idempotency_key: '',
    delivery_note_number: '',
    delivery_note_override_reason: '',
    note: '',
    lines: [] as { order_line_id: number; quantity: string }[],
});

const receiveError = (key: string): string | undefined =>
    (receiveForm.errors as unknown as Record<string, string | undefined>)[key];

const receiveRows = ref<ReceiveLine[]>([]);

const newKey = (): string =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : Date.now().toString(36) + Math.random().toString(36).slice(2, 12);

const closeReceive = (): void => {
    receivingOrder.value = null;
    receiveRows.value = [];
    receiveForm.reset();
    receiveForm.clearErrors();
};

const startReceive = (order: Order): void => {
    receiveForm.clearErrors();
    receiveForm.idempotency_key = newKey();
    receiveForm.delivery_note_number = '';
    receiveForm.delivery_note_override_reason = '';
    receiveForm.note = '';
    receivingOrder.value = order;
    receiveRows.value = order.lines.map((line) => ({
        order_line_id: line.id,
        label: (line.product_sku ?? '') + ' ' + line.description,
        ordered: line.quantity,
        received: line.received_quantity,
        remaining: line.remaining_quantity,
        quantity: line.remaining_quantity,
    }));
};

const hasIncoming = (): boolean =>
    receiveRows.value.some((row) => Number(row.quantity.replace(',', '.')) > 0);

const submitReceive = (): void => {
    const order = receivingOrder.value;

    if (order === null) {
        return;
    }

    if (!hasIncoming()) {
        receiveForm.setError(
            'lines',
            t('purchasing::purchasing.orders.receive.nothing'),
        );

        return;
    }

    receiveForm
        .transform((data) => ({
            ...data,
            lines: receiveRows.value
                .filter((row) => Number(row.quantity.replace(',', '.')) > 0)
                .map((row) => ({
                    order_line_id: row.order_line_id,
                    quantity: row.quantity,
                })),
        }))
        .post('/app/purchasing/orders/' + order.id + '/receipts', {
            preserveScroll: true,
            onSuccess: () => closeReceive(),
        });
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        onSuccess: () => resetForm(),
    };

    if (editingId.value === null) {
        orderForm.post('/app/purchasing/orders', options);

        return;
    }

    orderForm.put('/app/purchasing/orders/' + editingId.value, options);
};

const place = (order: Order): void => {
    if (
        window.confirm(
            t('purchasing::purchasing.orders.actions.place_confirm', {
                number: order.number,
            }),
        )
    ) {
        router.post(
            '/app/purchasing/orders/' + order.id + '/place',
            {},
            { preserveScroll: true },
        );
    }
};

const cancel = (order: Order): void => {
    if (
        window.confirm(
            t('purchasing::purchasing.orders.actions.cancel_confirm', {
                number: order.number,
            }),
        )
    ) {
        router.post(
            '/app/purchasing/orders/' + order.id + '/cancel',
            {},
            { preserveScroll: true },
        );
    }
};

const closingOrder = ref<Order | null>(null);

const closeForm = useForm({ reason: '' });

const startCloseShort = (order: Order): void => {
    closeForm.reset();
    closeForm.clearErrors();
    closingOrder.value = order;
};

const stopCloseShort = (): void => {
    closingOrder.value = null;
    closeForm.reset();
    closeForm.clearErrors();
};

const submitCloseShort = (): void => {
    const order = closingOrder.value;

    if (order === null) {
        return;
    }

    closeForm.post('/app/purchasing/orders/' + order.id + '/close-short', {
        preserveScroll: true,
        onSuccess: () => stopCloseShort(),
    });
};

const visit = (query: Record<string, string | number>): void => {
    router.get('/app/purchasing/orders', query, {
        preserveScroll: true,
        preserveState: true,
    });
};

const filterStatus = (event: Event): void => {
    const value = (event.target as HTMLSelectElement).value;

    visit(value === '' ? {} : { status: value });
};

const goToPage = (page: number): void => {
    visit({ ...(props.status ? { status: props.status } : {}), page });
};
</script>

<template>
    <Head :title="t('purchasing::purchasing.orders.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <Heading
            :title="t('purchasing::purchasing.orders.title')"
            :description="t('purchasing::purchasing.orders.description')"
        />

        <a
            href="/app/purchasing"
            class="w-fit text-sm text-primary underline-offset-4 hover:underline"
        >
            {{ t('purchasing::purchasing.orders.back') }}
        </a>

        <p
            v-if="
                canManage && (suppliers.length === 0 || locations.length === 0)
            "
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{
                suppliers.length === 0
                    ? t('purchasing::purchasing.orders.no_suppliers')
                    : t('purchasing::purchasing.no_locations')
            }}
        </p>

        <form
            v-if="canManage && suppliers.length > 0 && locations.length > 0"
            class="flex flex-col gap-4 rounded-lg border p-4"
            :class="
                editingId === null
                    ? 'border-border'
                    : 'border-primary/40 bg-muted/30'
            "
            @submit.prevent="submit"
        >
            <h2 class="text-lg font-semibold">
                {{
                    editingId === null
                        ? t('purchasing::purchasing.orders.form.new')
                        : t('purchasing::purchasing.orders.form.editing', {
                              number: editingNumber ?? 0,
                          })
                }}
            </h2>
            <div class="grid gap-4 sm:grid-cols-4">
                <div class="grid gap-2">
                    <Label for="order-supplier">{{
                        t('purchasing::purchasing.orders.form.supplier')
                    }}</Label>
                    <select
                        id="order-supplier"
                        v-model="orderForm.supplier_id"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="supplier in suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </select>
                    <InputError :message="orderForm.errors.supplier_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="order-location">{{
                        t('purchasing::purchasing.orders.form.location')
                    }}</Label>
                    <select
                        id="order-location"
                        v-model="orderForm.location_id"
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
                    <InputError :message="orderForm.errors.location_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="order-expected">{{
                        t('purchasing::purchasing.orders.form.expected_on')
                    }}</Label>
                    <Input
                        id="order-expected"
                        v-model="orderForm.expected_on"
                        type="date"
                    />
                    <InputError :message="orderForm.errors.expected_on" />
                </div>
                <div class="grid gap-2">
                    <Label for="order-note">{{
                        t('purchasing::purchasing.orders.form.note')
                    }}</Label>
                    <Input id="order-note" v-model="orderForm.note" />
                    <InputError :message="orderForm.errors.note" />
                </div>
            </div>

            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{ t('purchasing::purchasing.orders.form.lines') }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addLine"
                    >
                        {{ t('purchasing::purchasing.orders.form.add_line') }}
                    </Button>
                </div>

                <div
                    v-for="(line, index) in orderForm.lines"
                    :key="index"
                    class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-4">
                        <Label :for="'order-line-sku-' + index">{{
                            t('purchasing::purchasing.orders.form.product_sku')
                        }}</Label>
                        <Input
                            :id="'order-line-sku-' + index"
                            v-model="line.product_sku"
                            @blur="suggestPrice(index)"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.product_sku')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'order-line-qty-' + index">{{
                            t('purchasing::purchasing.orders.form.quantity')
                        }}</Label>
                        <Input
                            :id="'order-line-qty-' + index"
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
                        <Label :for="'order-line-cost-' + index">{{
                            t('purchasing::purchasing.orders.form.unit_cost')
                        }}</Label>
                        <Input
                            :id="'order-line-cost-' + index"
                            v-model="line.unit_cost"
                            inputmode="decimal"
                        />
                        <p
                            v-if="priceHints[index]"
                            class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                        >
                            <span>{{ hintText(priceHints[index]) }}</span>
                            <button
                                v-if="
                                    line.unit_cost !==
                                    priceHints[index].unit_cost
                                "
                                type="button"
                                class="text-primary underline-offset-4 hover:underline"
                                @click="useLastPrice(index)"
                            >
                                {{
                                    t(
                                        'purchasing::purchasing.orders.form.use_last_cost',
                                    )
                                }}
                            </button>
                        </p>
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.unit_cost')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'order-line-vat-' + index">{{
                            t('purchasing::purchasing.orders.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'order-line-vat-' + index"
                            v-model.number="line.vat_rate_bp"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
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
                            :disabled="orderForm.lines.length === 1"
                            @click="removeLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </div>
                <InputError :message="orderForm.errors.lines" />
                <InputError :message="fieldError('order')" />
            </div>

            <div class="flex items-center justify-end gap-2">
                <Button
                    v-if="editingId !== null"
                    type="button"
                    variant="ghost"
                    @click="resetForm"
                >
                    {{ t('purchasing::purchasing.orders.form.cancel_edit') }}
                </Button>
                <Button type="submit" :disabled="orderForm.processing">
                    <Spinner v-if="orderForm.processing" />
                    {{
                        editingId === null
                            ? t('purchasing::purchasing.orders.form.save_draft')
                            : t(
                                  'purchasing::purchasing.orders.form.save_changes',
                              )
                    }}
                </Button>
            </div>
        </form>

        <form
            v-if="canCloseOrders && closingOrder !== null"
            class="flex flex-col gap-4 rounded-lg border border-primary/40 bg-muted/30 p-4"
            @submit.prevent="submitCloseShort"
        >
            <h2 class="text-lg font-semibold">
                {{
                    t(
                        'purchasing::purchasing.orders.actions.close_short_title',
                        {
                            number: closingOrder.number,
                        },
                    )
                }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{
                    t('purchasing::purchasing.orders.actions.close_short_hint')
                }}
            </p>
            <div class="grid gap-2">
                <Label for="close-reason">{{
                    t('purchasing::purchasing.orders.actions.close_reason')
                }}</Label>
                <Input id="close-reason" v-model="closeForm.reason" />
                <InputError :message="closeForm.errors.reason" />
            </div>
            <div class="flex gap-2">
                <Button type="submit" :disabled="closeForm.processing">
                    {{
                        t(
                            'purchasing::purchasing.orders.actions.close_short_submit',
                        )
                    }}
                </Button>
                <Button type="button" variant="ghost" @click="stopCloseShort">
                    {{ t('purchasing::purchasing.orders.receive.cancel') }}
                </Button>
            </div>
        </form>

        <form
            v-if="canManage && receivingOrder !== null"
            class="flex flex-col gap-4 rounded-lg border border-primary/40 bg-muted/30 p-4"
            @submit.prevent="submitReceive"
        >
            <h2 class="text-lg font-semibold">
                {{
                    t('purchasing::purchasing.orders.receive.title', {
                        number: receivingOrder.number,
                    })
                }}
            </h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="receive-delivery-note">{{
                        t(
                            'purchasing::purchasing.orders.receive.delivery_note_number',
                        )
                    }}</Label>
                    <Input
                        id="receive-delivery-note"
                        v-model="receiveForm.delivery_note_number"
                    />
                    <InputError
                        :message="receiveForm.errors.delivery_note_number"
                    />
                </div>
                <div
                    v-if="receiveError('delivery_note_conflict')"
                    class="grid gap-2 rounded-md border border-amber-500/60 bg-amber-500/10 p-3 sm:col-span-2"
                >
                    <p class="text-sm font-medium">
                        {{
                            t(
                                'purchasing::purchasing.orders.receive.delivery_note_conflict_title',
                            )
                        }}
                    </p>
                    <InputError
                        :message="receiveError('delivery_note_conflict')"
                    />
                    <Label for="receive-delivery-note-override">{{
                        t(
                            'purchasing::purchasing.orders.receive.delivery_note_override_reason',
                        )
                    }}</Label>
                    <Input
                        id="receive-delivery-note-override"
                        v-model="receiveForm.delivery_note_override_reason"
                    />
                    <InputError
                        :message="
                            receiveForm.errors.delivery_note_override_reason
                        "
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="receive-note">{{
                        t('purchasing::purchasing.orders.receive.note')
                    }}</Label>
                    <Input id="receive-note" v-model="receiveForm.note" />
                    <InputError :message="receiveForm.errors.note" />
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium"></TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.receive.ordered',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.receive.received',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.receive.remaining',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.receive.incoming',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="row in receiveRows"
                            :key="row.order_line_id"
                        >
                            <TableCell>{{ row.label }}</TableCell>
                            <TableCell>{{ row.ordered }}</TableCell>
                            <TableCell>{{
                                formatQuantity(row.received)
                            }}</TableCell>
                            <TableCell>{{
                                formatQuantity(row.remaining)
                            }}</TableCell>
                            <TableCell>
                                <Input
                                    v-model="row.quantity"
                                    inputmode="decimal"
                                    class="w-28"
                                />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <InputError :message="receiveForm.errors.lines" />
            <InputError :message="receiveForm.errors.idempotency_key" />
            <InputError
                :message="
                    (receiveForm.errors as Record<string, string | undefined>)[
                        'order'
                    ]
                "
            />

            <div class="flex items-center justify-end gap-2">
                <Button type="button" variant="ghost" @click="closeReceive">
                    {{ t('purchasing::purchasing.orders.receive.cancel') }}
                </Button>
                <Button type="submit" :disabled="receiveForm.processing">
                    <Spinner v-if="receiveForm.processing" />
                    {{ t('purchasing::purchasing.orders.receive.submit') }}
                </Button>
            </div>
        </form>

        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <select
                    :value="status ?? ''"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="filterStatus"
                >
                    <option value="">
                        {{ t('purchasing::purchasing.orders.all_statuses') }}
                    </option>
                    <option
                        v-for="option in statuses"
                        :key="option"
                        :value="option"
                    >
                        {{ statusLabel(option) }}
                    </option>
                </select>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.columns.number',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.columns.supplier',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.columns.status',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'purchasing::purchasing.orders.columns.gross',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="order in orders"
                            :key="order.id"
                            class="align-top"
                        >
                            <TableCell class="font-mono text-xs">
                                {{ order.number }}
                            </TableCell>
                            <TableCell>
                                {{ order.supplier_name ?? '–' }}
                                <div
                                    v-if="order.expected_on"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'purchasing::purchasing.orders.columns.expected_on',
                                        )
                                    }}: {{ order.expected_on }}
                                </div>
                                <div
                                    v-for="line in order.lines"
                                    :key="line.id"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        formatQuantity(line.received_quantity)
                                    }}
                                    / {{ formatQuantity(line.quantity) }} ×
                                    {{ line.description }} —
                                    {{ line.gross_total_formatted }}
                                </div>
                            </TableCell>
                            <TableCell>
                                {{ statusLabel(order.status) }}
                            </TableCell>
                            <TableCell>
                                <div class="font-medium">
                                    {{ order.gross_total_formatted }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        t('purchasing::purchasing.totals.net')
                                    }}: {{ order.net_total_formatted }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div
                                    v-if="canManage"
                                    class="flex flex-wrap justify-end gap-2"
                                >
                                    <Button
                                        v-if="order.editable"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(order)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.orders.actions.edit',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="order.can_place"
                                        type="button"
                                        size="sm"
                                        @click="place(order)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.orders.actions.place',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="order.can_receive"
                                        type="button"
                                        size="sm"
                                        @click="startReceive(order)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.orders.receive.open',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="order.can_cancel"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        @click="cancel(order)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.orders.actions.cancel',
                                            )
                                        }}
                                    </Button>
                                </div>
                                <div
                                    v-if="
                                        canCloseOrders && order.can_close_short
                                    "
                                    class="mt-2 flex flex-wrap justify-end gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startCloseShort(order)"
                                    >
                                        {{
                                            t(
                                                'purchasing::purchasing.orders.actions.close_short',
                                            )
                                        }}
                                    </Button>
                                </div>
                                <p
                                    v-if="order.close_reason"
                                    class="mt-2 text-right text-xs text-muted-foreground"
                                >
                                    {{ order.close_reason }}
                                </p>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="orders.length === 0">
                            <TableCell
                                colspan="5"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('purchasing::purchasing.orders.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div
                v-if="pagination.last_page > 1"
                class="flex items-center justify-end gap-3 text-sm"
            >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="pagination.current_page <= 1"
                    @click="goToPage(pagination.current_page - 1)"
                >
                    ‹
                </Button>
                <span>
                    {{
                        t('purchasing::purchasing.orders.page', {
                            current: pagination.current_page,
                            last: pagination.last_page,
                        })
                    }}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="pagination.current_page >= pagination.last_page"
                    @click="goToPage(pagination.current_page + 1)"
                >
                    ›
                </Button>
            </div>
        </div>
    </div>
</template>
