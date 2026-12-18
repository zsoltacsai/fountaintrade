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
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    destroy as destroyInvoice,
    index as listInvoices,
    store as storeInvoice,
    update as updateInvoice,
} from '@/routes/invoicing';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import InvoiceCurrencyFields from '@/components/invoicing/InvoiceCurrencyFields.vue';
import InvoiceDeliveryDialog from '@/components/invoicing/InvoiceDeliveryDialog.vue';
import { isoDate, manualSourceName } from '@/lib/foreignCurrency';
import type { ForeignCurrency } from '@/lib/foreignCurrency';

type InvoiceLine = {
    id: number;
    description: string;
    quantity: string;
    unit_price_net_major: string;
    unit_price_net_formatted: string;
    vat_rate_bp: number;
    unit: string | null;
    vat_rate_code: string | null;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
};

type Invoice = {
    id: number;
    status: 'draft' | 'issued' | 'uncertain';
    invoice_number: string | null;
    invoice_type: 'normal' | 'modification' | 'storno';
    original_invoice_id: number | null;
    has_pdf: boolean;
    status_label: string;
    uncertain_reason_label: string | null;
    tax_reporting?: {
        state: string;
        label: string;
        attempts: number;
        due_at: string;
        first_sent_at: string | null;
        accepted_at: string | null;
        last_outcome_code: string | null;
        can_retry?: boolean;
    } | null;
    buyer_name: string;
    buyer_tax_number: string | null;
    buyer_country_code: string;
    buyer_postal_code: string | null;
    buyer_city: string | null;
    buyer_state: string | null;
    buyer_address_line: string | null;
    buyer_street: string | null;
    buyer_house_number: string | null;
    invoice_date: string | null;
    fulfillment_date: string | null;
    due_date: string | null;
    payment_method: string | null;
    language_code: string | null;
    currency: string;
    exchange_rate: string | null;
    exchange_rate_source: string | null;
    exchange_rate_date: string | null;
    tax_total_tax_currency_formatted: string | null;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    note: string | null;
    created_at: string;
    lines: InvoiceLine[];
};

const props = defineProps<{
    currency: string;
    invoices: Invoice[];
    pagination: {
        page: number;
        per_page: number;
        total: number;
        last_page: number;
    };
    filters: { search: string; status: string };
    canManage: boolean;
    canIssue: boolean;
    canSend: boolean;
    deliveryEmailEnabled: boolean;
    billingoSettingsUrl: string | null;
    navIncomingSettingsUrl: string | null;
    receiptDataSettingsUrl: string | null;
    foreignCurrency: ForeignCurrency | null;
    exchangeRateSettingsUrl: string | null;
}>();

const { t, formatQuantity } = useI18n();

const page = usePage();
const invoiceError = computed(() => page.props.errors?.invoice ?? '');

const searchTerm = ref(props.filters.search);
const statusFilter = ref(props.filters.status);

function loadList(page: number): void {
    router.get(
        listInvoices.url(),
        {
            search: searchTerm.value || undefined,
            status: statusFilter.value || undefined,
            page: page > 1 ? page : undefined,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    searchTerm.value = '';
    statusFilter.value = '';
    loadList(1);
}

const editingId = ref<number | null>(null);
const modificationOriginalId = ref<number | null>(null);
const today = (): string => {
    const date = new Date();
    const offset = date.getTimezoneOffset();
    return new Date(date.getTime() - offset * 60_000)
        .toISOString()
        .slice(0, 10);
};

const createForm = useForm({
    buyer_name: '',
    buyer_tax_number: '',
    buyer_country_code: 'HU',
    buyer_postal_code: '',
    buyer_city: '',
    buyer_state: '',
    buyer_address_line: '',
    buyer_street: '',
    buyer_house_number: '',
    invoice_date: today(),
    fulfillment_date: '',
    due_date: '',
    payment_method: 'transfer',
    language_code: 'hu',
    currency_code: props.currency,
    exchange_rate: '',
    exchange_rate_source: '',
    exchange_rate_date: '',
    note: '',
    lines: [
        {
            description: '',
            quantity: '1',
            unit_price: '0.00',
            vat_rate_bp: 2700,
            unit: '',
            vat_rate_code: '',
        },
    ],
});

const editForm = useForm({
    buyer_name: '',
    buyer_tax_number: '',
    buyer_country_code: 'HU',
    buyer_postal_code: '',
    buyer_city: '',
    buyer_state: '',
    buyer_address_line: '',
    buyer_street: '',
    buyer_house_number: '',
    invoice_date: '',
    fulfillment_date: '',
    due_date: '',
    payment_method: 'transfer',
    language_code: 'hu',
    currency_code: props.currency,
    exchange_rate: '',
    exchange_rate_source: '',
    exchange_rate_date: '',
    note: '',
    lines: [
        {
            description: '',
            quantity: '1',
            unit_price: '0.00',
            vat_rate_bp: 2700,
            unit: '',
            vat_rate_code: '',
        },
    ],
});

const fieldError = (key: string): string | undefined =>
    (createForm.errors as unknown as Record<string, string | undefined>)[key];

const editFieldError = (key: string): string | undefined =>
    (editForm.errors as unknown as Record<string, string | undefined>)[key];

const addLine = (): void => {
    createForm.lines.push({
        description: '',
        quantity: '1',
        unit_price: '0.00',
        vat_rate_bp: 2700,
        unit: '',
        vat_rate_code: '',
    });
};

const removeLine = (index: number): void => {
    if (createForm.lines.length > 1) {
        createForm.lines.splice(index, 1);
    }
};

const addEditLine = (): void => {
    editForm.lines.push({
        description: '',
        quantity: '1',
        unit_price: '0.00',
        vat_rate_bp: 2700,
        unit: '',
        vat_rate_code: '',
    });
};

const removeEditLine = (index: number): void => {
    if (editForm.lines.length > 1) {
        editForm.lines.splice(index, 1);
    }
};

const submitCreate = (): void => {
    const url =
        modificationOriginalId.value === null
            ? storeInvoice.url()
            : `/app/invoicing/${modificationOriginalId.value}/modifications`;

    createForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'buyer_name',
                'buyer_tax_number',
                'buyer_postal_code',
                'buyer_city',
                'buyer_state',
                'buyer_address_line',
                'buyer_street',
                'buyer_house_number',
                'invoice_date',
                'fulfillment_date',
                'due_date',
                'payment_method',
                'language_code',
                'currency_code',
                'exchange_rate',
                'exchange_rate_source',
                'exchange_rate_date',
                'note',
            );
            modificationOriginalId.value = null;
            createForm.lines = [
                {
                    description: '',
                    quantity: '1',
                    unit_price: '0.00',
                    vat_rate_bp: 2700,
                    unit: '',
                    vat_rate_code: '',
                },
            ];
        },
    });
};

const applyCurrency = (
    form: typeof createForm | typeof editForm,
    invoice: Invoice,
): void => {
    const manual =
        props.foreignCurrency?.basis === 'manual' &&
        invoice.currency !== props.currency;

    form.currency_code = invoice.currency;
    form.exchange_rate = manual ? (invoice.exchange_rate ?? '') : '';
    form.exchange_rate_source = manual
        ? manualSourceName(invoice.exchange_rate_source)
        : '';
    form.exchange_rate_date = manual ? isoDate(invoice.exchange_rate_date) : '';
};

const rateSource = (invoice: Invoice): string =>
    invoice.exchange_rate_source === 'mnb' ||
    invoice.exchange_rate_source === 'ecb'
        ? t(
              `invoicing::invoicing.currency.basis.${invoice.exchange_rate_source}`,
          )
        : manualSourceName(invoice.exchange_rate_source);

const startEdit = (invoice: Invoice): void => {
    if (invoice.status !== 'draft' || invoice.invoice_type === 'storno') {
        return;
    }

    editingId.value = invoice.id;
    editForm.clearErrors();
    editForm.buyer_name = invoice.buyer_name;
    editForm.buyer_tax_number = invoice.buyer_tax_number ?? '';
    editForm.buyer_country_code = invoice.buyer_country_code;
    editForm.buyer_postal_code = invoice.buyer_postal_code ?? '';
    editForm.buyer_city = invoice.buyer_city ?? '';
    editForm.buyer_state = invoice.buyer_state ?? '';
    editForm.buyer_address_line = invoice.buyer_address_line ?? '';
    editForm.buyer_street = invoice.buyer_street ?? '';
    editForm.buyer_house_number = invoice.buyer_house_number ?? '';
    editForm.invoice_date = invoice.invoice_date ?? '';
    editForm.fulfillment_date = invoice.fulfillment_date ?? '';
    editForm.due_date = invoice.due_date ?? '';
    editForm.payment_method = invoice.payment_method ?? 'transfer';
    editForm.language_code = invoice.language_code ?? 'hu';
    applyCurrency(editForm, invoice);
    editForm.note = invoice.note ?? '';
    editForm.lines = invoice.lines.map((line) => ({
        description: line.description,
        quantity: line.quantity,
        unit_price: line.unit_price_net_major,
        vat_rate_bp: line.vat_rate_bp,
        unit: line.unit ?? '',
        vat_rate_code: line.vat_rate_code ?? '',
    }));
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateInvoice.url(editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'draft') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.delete_confirm', { id: invoice.id }),
        )
    ) {
        return;
    }

    router.delete(destroyInvoice.url(invoice.id), { preserveScroll: true });
};

const startModification = (invoice: Invoice): void => {
    if (invoice.status !== 'issued' || invoice.invoice_type === 'storno') {
        return;
    }

    modificationOriginalId.value = invoice.id;
    createForm.clearErrors();
    createForm.buyer_name = invoice.buyer_name;
    createForm.buyer_tax_number = invoice.buyer_tax_number ?? '';
    createForm.buyer_country_code = invoice.buyer_country_code;
    createForm.buyer_postal_code = invoice.buyer_postal_code ?? '';
    createForm.buyer_city = invoice.buyer_city ?? '';
    createForm.buyer_state = invoice.buyer_state ?? '';
    createForm.buyer_address_line = invoice.buyer_address_line ?? '';
    createForm.buyer_street = invoice.buyer_street ?? '';
    createForm.buyer_house_number = invoice.buyer_house_number ?? '';
    createForm.invoice_date = today();
    createForm.fulfillment_date = invoice.fulfillment_date ?? '';
    createForm.due_date = invoice.due_date ?? '';
    createForm.payment_method = invoice.payment_method ?? 'transfer';
    createForm.language_code = invoice.language_code ?? 'hu';
    applyCurrency(createForm, invoice);
    createForm.note = '';
    createForm.lines = invoice.lines.map((line) => ({
        description: line.description,
        quantity: line.quantity,
        unit_price: line.unit_price_net_major,
        vat_rate_bp: line.vat_rate_bp,
        unit: line.unit ?? '',
        vat_rate_code: line.vat_rate_code ?? '',
    }));
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const createStorno = (invoice: Invoice): void => {
    if (invoice.status !== 'issued' || invoice.invoice_type === 'storno') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.storno_confirm', {
                number: invoice.invoice_number ?? invoice.id,
            }),
        )
    ) {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/storno`,
        {},
        { preserveScroll: true },
    );
};

const issueInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'draft') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.issue_confirm', {
                number: invoice.invoice_number ?? invoice.id,
            }),
        )
    ) {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/issue`,
        { operation_key: crypto.randomUUID() },
        { preserveScroll: true },
    );
};

const deliveryInvoice = ref<Invoice | null>(null);

const retryTaxReport = (invoice: Invoice): void => {
    if (!invoice.tax_reporting?.can_retry) {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.tax_reporting.retry_confirm', {
                number: invoice.invoice_number ?? invoice.id,
            }),
        )
    ) {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/tax-report/retry`,
        {},
        { preserveScroll: true },
    );
};

const reconcileInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'uncertain') {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/reconcile`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="t('invoicing::invoicing.title')" />

    <PageContainer>
        <Heading
            :title="t('invoicing::invoicing.title')"
            :description="t('invoicing::invoicing.description')"
        />

        <div
            v-if="invoiceError"
            role="alert"
            class="rounded-md border border-red-300 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950"
            data-test="invoice-error"
        >
            <InputError :message="invoiceError" />
        </div>

        <ActionLinkBar>
            <ActionLink href="/app/invoicing/help">
                {{ t('invoicing::invoicing.help.nav') }}
            </ActionLink>
            <ActionLink
                v-if="canManage && billingoSettingsUrl"
                :href="billingoSettingsUrl"
            >
                {{ t('invoicing-billingo::billingo.nav') }}
            </ActionLink>
            <ActionLink
                v-if="canManage && navIncomingSettingsUrl"
                :href="navIncomingSettingsUrl"
            >
                {{ t('invoicing-nav-incoming::nav.settings_link') }}
            </ActionLink>
            <ActionLink
                v-if="canManage && receiptDataSettingsUrl"
                :href="receiptDataSettingsUrl"
            >
                {{ t('receipt-data::receipt.nav') }}
            </ActionLink>
            <ActionLink
                v-if="exchangeRateSettingsUrl"
                :href="exchangeRateSettingsUrl"
                data-test="exchange-rate-settings-link"
            >
                {{ t('invoicing::invoicing.currency.nav') }}
            </ActionLink>
        </ActionLinkBar>

        <PageSection
            as="form"
            v-if="canManage && editingId === null"
            class="grid gap-4 sm:grid-cols-3"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="invoice-buyer-name">{{
                    t('invoicing::invoicing.form.buyer_name')
                }}</Label>
                <Input
                    id="invoice-buyer-name"
                    v-model="createForm.buyer_name"
                    required
                    :placeholder="
                        t('invoicing::invoicing.form.buyer_name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.buyer_name" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-tax">{{
                    t('invoicing::invoicing.form.buyer_tax_number')
                }}</Label>
                <Input
                    id="invoice-buyer-tax"
                    v-model="createForm.buyer_tax_number"
                    :placeholder="
                        t(
                            'invoicing::invoicing.form.buyer_tax_number_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.buyer_tax_number" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-country">{{
                    t('invoicing::invoicing.form.buyer_country')
                }}</Label>
                <Input
                    id="invoice-buyer-country"
                    v-model="createForm.buyer_country_code"
                    maxlength="2"
                    required
                />
                <InputError :message="createForm.errors.buyer_country_code" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-postal">{{
                    t('invoicing::invoicing.form.buyer_postal_code')
                }}</Label>
                <Input
                    id="invoice-buyer-postal"
                    v-model="createForm.buyer_postal_code"
                />
                <InputError :message="createForm.errors.buyer_postal_code" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-city">{{
                    t('invoicing::invoicing.form.buyer_city')
                }}</Label>
                <Input
                    id="invoice-buyer-city"
                    v-model="createForm.buyer_city"
                />
                <InputError :message="createForm.errors.buyer_city" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-state">{{
                    t('invoicing::invoicing.form.buyer_state')
                }}</Label>
                <Input
                    id="invoice-buyer-state"
                    v-model="createForm.buyer_state"
                    maxlength="8"
                />
                <InputError :message="createForm.errors.buyer_state" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-address">{{
                    t('invoicing::invoicing.form.buyer_address_line')
                }}</Label>
                <Input
                    id="invoice-buyer-address"
                    v-model="createForm.buyer_address_line"
                />
                <InputError :message="createForm.errors.buyer_address_line" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-street">{{
                    t('invoicing::invoicing.form.buyer_street')
                }}</Label>
                <Input
                    id="invoice-buyer-street"
                    v-model="createForm.buyer_street"
                />
                <InputError :message="createForm.errors.buyer_street" />
            </div>
            <div class="grid gap-2">
                <Label for="invoice-buyer-house-number">{{
                    t('invoicing::invoicing.form.buyer_house_number')
                }}</Label>
                <Input
                    id="invoice-buyer-house-number"
                    v-model="createForm.buyer_house_number"
                />
                <InputError :message="createForm.errors.buyer_house_number" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-date">{{
                    t('invoicing::invoicing.form.invoice_date')
                }}</Label>
                <Input
                    id="invoice-date"
                    v-model="createForm.invoice_date"
                    type="date"
                />
                <InputError :message="createForm.errors.invoice_date" />
            </div>
            <div class="grid gap-2">
                <Label for="invoice-fulfillment-date">{{
                    t('invoicing::invoicing.form.fulfillment_date')
                }}</Label>
                <Input
                    id="invoice-fulfillment-date"
                    v-model="createForm.fulfillment_date"
                    type="date"
                />
                <InputError :message="createForm.errors.fulfillment_date" />
            </div>
            <div class="grid gap-2">
                <Label for="invoice-due-date">{{
                    t('invoicing::invoicing.form.due_date')
                }}</Label>
                <Input
                    id="invoice-due-date"
                    v-model="createForm.due_date"
                    type="date"
                />
                <InputError :message="createForm.errors.due_date" />
            </div>
            <div class="grid gap-2">
                <Label for="invoice-payment-method">{{
                    t('invoicing::invoicing.form.payment_method')
                }}</Label>
                <NativeSelect
                    id="invoice-payment-method"
                    v-model="createForm.payment_method"
                >
                    <option value="transfer">
                        {{ t('invoicing::invoicing.form.payment_transfer') }}
                    </option>
                    <option value="cash">
                        {{ t('invoicing::invoicing.form.payment_cash') }}
                    </option>
                    <option value="card">
                        {{ t('invoicing::invoicing.form.payment_card') }}
                    </option>
                </NativeSelect>
                <InputError :message="createForm.errors.payment_method" />
            </div>
            <div class="grid gap-2">
                <Label for="invoice-language">{{
                    t('invoicing::invoicing.form.language')
                }}</Label>
                <NativeSelect
                    id="invoice-language"
                    v-model="createForm.language_code"
                >
                    <option value="hu">Magyar</option>
                    <option value="en">English</option>
                </NativeSelect>
                <InputError :message="createForm.errors.language_code" />
            </div>

            <InvoiceCurrencyFields
                v-if="foreignCurrency"
                id-prefix="invoice"
                v-model:currency="createForm.currency_code"
                v-model:rate="createForm.exchange_rate"
                v-model:source="createForm.exchange_rate_source"
                v-model:rate-date="createForm.exchange_rate_date"
                :base-currency="currency"
                :foreign-currency="foreignCurrency"
                :settings-url="exchangeRateSettingsUrl"
                :errors="createForm.errors"
            />

            <div class="grid gap-3 sm:col-span-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{
                            modificationOriginalId === null
                                ? t('invoicing::invoicing.form.lines')
                                : t(
                                      'invoicing::invoicing.form.modification_of',
                                      { id: modificationOriginalId },
                                  )
                        }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addLine"
                    >
                        {{ t('invoicing::invoicing.form.add_line') }}
                    </Button>
                </div>

                <PageSection
                    as="div"
                    v-for="(line, index) in createForm.lines"
                    :key="index"
                    class="grid gap-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-4">
                        <Label :for="'invoice-line-desc-' + index">{{
                            t('invoicing::invoicing.form.description')
                        }}</Label>
                        <Input
                            :id="'invoice-line-desc-' + index"
                            v-model="line.description"
                            :placeholder="
                                t(
                                    'invoicing::invoicing.form.description_placeholder',
                                )
                            "
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.description')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-1">
                        <Label :for="'invoice-line-qty-' + index">{{
                            t('invoicing::invoicing.form.quantity')
                        }}</Label>
                        <Input
                            :id="'invoice-line-qty-' + index"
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
                        <Label :for="'invoice-line-unit-' + index">{{
                            t('invoicing::invoicing.form.unit')
                        }}</Label>
                        <Input
                            :id="'invoice-line-unit-' + index"
                            v-model="line.unit"
                        />
                        <InputError
                            :message="fieldError('lines.' + index + '.unit')"
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'invoice-line-price-' + index">{{
                            t('invoicing::invoicing.form.unit_price')
                        }}</Label>
                        <Input
                            :id="'invoice-line-price-' + index"
                            v-model="line.unit_price"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.unit_price')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'invoice-line-vat-' + index">{{
                            t('invoicing::invoicing.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'invoice-line-vat-' + index"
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
                        <Label :for="'invoice-line-vat-code-' + index">{{
                            t('invoicing::invoicing.form.vat_treatment')
                        }}</Label>
                        <Input
                            :id="'invoice-line-vat-code-' + index"
                            v-model="line.vat_rate_code"
                            placeholder="standard"
                        />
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
                </PageSection>
                <InputError :message="createForm.errors.lines" />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="invoice-note">{{
                    t('invoicing::invoicing.form.note')
                }}</Label>
                <Input
                    id="invoice-note"
                    v-model="createForm.note"
                    :placeholder="
                        t('invoicing::invoicing.form.note_placeholder')
                    "
                />
                <InputError :message="createForm.errors.note" />
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="createForm.processing">
                    <Spinner v-if="createForm.processing" />
                    {{
                        modificationOriginalId === null
                            ? t('invoicing::invoicing.form.create')
                            : t('invoicing::invoicing.form.create_modification')
                    }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canManage && editingId !== null"
            class="grid gap-4 sm:grid-cols-3"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-buyer-name">{{
                    t('invoicing::invoicing.form.buyer_name')
                }}</Label>
                <Input
                    id="edit-buyer-name"
                    v-model="editForm.buyer_name"
                    required
                />
                <InputError :message="editForm.errors.buyer_name" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-country">{{
                    t('invoicing::invoicing.form.buyer_country')
                }}</Label>
                <Input
                    id="edit-buyer-country"
                    v-model="editForm.buyer_country_code"
                    maxlength="2"
                    required
                />
                <InputError :message="editForm.errors.buyer_country_code" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-tax">{{
                    t('invoicing::invoicing.form.buyer_tax_number')
                }}</Label>
                <Input
                    id="edit-buyer-tax"
                    v-model="editForm.buyer_tax_number"
                />
                <InputError :message="editForm.errors.buyer_tax_number" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-postal">{{
                    t('invoicing::invoicing.form.buyer_postal_code')
                }}</Label>
                <Input
                    id="edit-buyer-postal"
                    v-model="editForm.buyer_postal_code"
                />
                <InputError :message="editForm.errors.buyer_postal_code" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-city">{{
                    t('invoicing::invoicing.form.buyer_city')
                }}</Label>
                <Input id="edit-buyer-city" v-model="editForm.buyer_city" />
                <InputError :message="editForm.errors.buyer_city" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-state">{{
                    t('invoicing::invoicing.form.buyer_state')
                }}</Label>
                <Input
                    id="edit-buyer-state"
                    v-model="editForm.buyer_state"
                    maxlength="8"
                />
                <InputError :message="editForm.errors.buyer_state" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-address">{{
                    t('invoicing::invoicing.form.buyer_address_line')
                }}</Label>
                <Input
                    id="edit-buyer-address"
                    v-model="editForm.buyer_address_line"
                />
                <InputError :message="editForm.errors.buyer_address_line" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-buyer-street">{{
                    t('invoicing::invoicing.form.buyer_street')
                }}</Label>
                <Input id="edit-buyer-street" v-model="editForm.buyer_street" />
                <InputError :message="editForm.errors.buyer_street" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-house-number">{{
                    t('invoicing::invoicing.form.buyer_house_number')
                }}</Label>
                <Input
                    id="edit-buyer-house-number"
                    v-model="editForm.buyer_house_number"
                />
                <InputError :message="editForm.errors.buyer_house_number" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-invoice-date">{{
                    t('invoicing::invoicing.form.invoice_date')
                }}</Label>
                <Input
                    id="edit-invoice-date"
                    v-model="editForm.invoice_date"
                    type="date"
                />
                <InputError :message="editForm.errors.invoice_date" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-invoice-fulfillment-date">{{
                    t('invoicing::invoicing.form.fulfillment_date')
                }}</Label>
                <Input
                    id="edit-invoice-fulfillment-date"
                    v-model="editForm.fulfillment_date"
                    type="date"
                />
                <InputError :message="editForm.errors.fulfillment_date" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-invoice-due-date">{{
                    t('invoicing::invoicing.form.due_date')
                }}</Label>
                <Input
                    id="edit-invoice-due-date"
                    v-model="editForm.due_date"
                    type="date"
                />
                <InputError :message="editForm.errors.due_date" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-invoice-payment-method">{{
                    t('invoicing::invoicing.form.payment_method')
                }}</Label>
                <NativeSelect
                    id="edit-invoice-payment-method"
                    v-model="editForm.payment_method"
                >
                    <option value="transfer">
                        {{ t('invoicing::invoicing.form.payment_transfer') }}
                    </option>
                    <option value="cash">
                        {{ t('invoicing::invoicing.form.payment_cash') }}
                    </option>
                    <option value="card">
                        {{ t('invoicing::invoicing.form.payment_card') }}
                    </option>
                </NativeSelect>
                <InputError :message="editForm.errors.payment_method" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-invoice-language">{{
                    t('invoicing::invoicing.form.language')
                }}</Label>
                <NativeSelect
                    id="edit-invoice-language"
                    v-model="editForm.language_code"
                >
                    <option value="hu">Magyar</option>
                    <option value="en">English</option>
                </NativeSelect>
                <InputError :message="editForm.errors.language_code" />
            </div>

            <InvoiceCurrencyFields
                v-if="foreignCurrency"
                id-prefix="edit-invoice"
                v-model:currency="editForm.currency_code"
                v-model:rate="editForm.exchange_rate"
                v-model:source="editForm.exchange_rate_source"
                v-model:rate-date="editForm.exchange_rate_date"
                :base-currency="currency"
                :foreign-currency="foreignCurrency"
                :settings-url="exchangeRateSettingsUrl"
                :errors="editForm.errors"
            />

            <div class="grid gap-3 sm:col-span-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{ t('invoicing::invoicing.form.lines') }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addEditLine"
                    >
                        {{ t('invoicing::invoicing.form.add_line') }}
                    </Button>
                </div>

                <PageSection
                    as="div"
                    v-for="(line, index) in editForm.lines"
                    :key="index"
                    class="grid gap-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-4">
                        <Label :for="'edit-line-desc-' + index">{{
                            t('invoicing::invoicing.form.description')
                        }}</Label>
                        <Input
                            :id="'edit-line-desc-' + index"
                            v-model="line.description"
                        />
                        <InputError
                            :message="
                                editFieldError(
                                    'lines.' + index + '.description',
                                )
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-1">
                        <Label :for="'edit-line-qty-' + index">{{
                            t('invoicing::invoicing.form.quantity')
                        }}</Label>
                        <Input
                            :id="'edit-line-qty-' + index"
                            v-model="line.quantity"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                editFieldError('lines.' + index + '.quantity')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-unit-' + index">{{
                            t('invoicing::invoicing.form.unit')
                        }}</Label>
                        <Input
                            :id="'edit-line-unit-' + index"
                            v-model="line.unit"
                        />
                        <InputError
                            :message="
                                editFieldError('lines.' + index + '.unit')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-price-' + index">{{
                            t('invoicing::invoicing.form.unit_price')
                        }}</Label>
                        <Input
                            :id="'edit-line-price-' + index"
                            v-model="line.unit_price"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                editFieldError('lines.' + index + '.unit_price')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-vat-' + index">{{
                            t('invoicing::invoicing.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'edit-line-vat-' + index"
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
                                editFieldError(
                                    'lines.' + index + '.vat_rate_bp',
                                )
                            "
                        />
                        <Label :for="'edit-line-vat-code-' + index">{{
                            t('invoicing::invoicing.form.vat_treatment')
                        }}</Label>
                        <Input
                            :id="'edit-line-vat-code-' + index"
                            v-model="line.vat_rate_code"
                            placeholder="standard"
                        />
                        <InputError
                            :message="
                                editFieldError(
                                    'lines.' + index + '.vat_rate_code',
                                )
                            "
                        />
                    </div>
                    <div class="flex items-end justify-end sm:col-span-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="editForm.lines.length === 1"
                            @click="removeEditLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </PageSection>
                <InputError :message="editForm.errors.lines" />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="edit-invoice-note">{{
                    t('invoicing::invoicing.form.note')
                }}</Label>
                <Input id="edit-invoice-note" v-model="editForm.note" />
                <InputError :message="editForm.errors.note" />
            </div>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('invoicing::invoicing.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('invoicing::invoicing.form.update') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            class="flex flex-wrap items-end gap-2"
            @submit.prevent="loadList(1)"
        >
            <div class="grid gap-1">
                <Label for="invoice-search">{{
                    t('invoicing::invoicing.list.search')
                }}</Label>
                <Input
                    id="invoice-search"
                    v-model="searchTerm"
                    type="search"
                    maxlength="80"
                    class="w-64"
                    :placeholder="
                        t('invoicing::invoicing.list.search_placeholder')
                    "
                />
            </div>
            <div class="grid gap-1">
                <Label for="invoice-status">{{
                    t('invoicing::invoicing.list.status')
                }}</Label>
                <NativeSelect
                    id="invoice-status"
                    v-model="statusFilter"
                    @change="loadList(1)"
                >
                    <option value="">
                        {{ t('invoicing::invoicing.list.status_all') }}
                    </option>
                    <option value="draft">
                        {{ t('invoicing::invoicing.list.status_draft') }}
                    </option>
                    <option value="issued">
                        {{ t('invoicing::invoicing.list.status_issued') }}
                    </option>
                    <option value="uncertain">
                        {{ t('invoicing::invoicing.list.status_uncertain') }}
                    </option>
                </NativeSelect>
            </div>
            <Button type="submit" variant="secondary">
                {{ t('invoicing::invoicing.list.filter') }}
            </Button>
            <Button
                v-if="filters.search || filters.status"
                type="button"
                variant="ghost"
                @click="resetFilters"
            >
                {{ t('invoicing::invoicing.list.reset') }}
            </Button>
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>#</TableHead>
                        <TableHead>
                            {{ t('invoicing::invoicing.form.buyer_name') }}
                        </TableHead>
                        <TableHead>
                            {{ t('invoicing::invoicing.totals.gross') }}
                        </TableHead>
                        <TableHead>
                            {{ t('invoicing::invoicing.form.lines') }}
                        </TableHead>
                        <TableHead class="text-right"></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="invoice in invoices"
                        :key="invoice.id"
                        class="align-top"
                    >
                        <TableCell class="font-mono text-xs">
                            {{ invoice.invoice_number ?? invoice.id }}
                            <div class="text-muted-foreground">
                                {{ invoice.status_label }}
                            </div>
                            <div
                                v-if="invoice.uncertain_reason_label"
                                class="mt-1 max-w-56 font-sans text-xs text-amber-700 dark:text-amber-400"
                            >
                                {{ invoice.uncertain_reason_label }}
                            </div>
                            <div
                                v-if="invoice.tax_reporting"
                                class="mt-1 max-w-56 font-sans text-xs text-muted-foreground"
                                :data-state="invoice.tax_reporting.state"
                                data-test="tax-reporting-state"
                            >
                                {{ invoice.tax_reporting.label }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <div class="font-medium">
                                {{ invoice.buyer_name }}
                            </div>
                            <div
                                v-if="invoice.buyer_tax_number"
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ invoice.buyer_tax_number }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ invoice.buyer_country_code }}
                                {{ invoice.buyer_postal_code ?? '' }}
                                {{ invoice.buyer_city ?? '' }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <div class="font-medium">
                                {{ invoice.gross_total_formatted }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ t('invoicing::invoicing.totals.net') }}:
                                {{ invoice.net_total_formatted }} ·
                                {{ t('invoicing::invoicing.totals.vat') }}:
                                {{ invoice.vat_total_formatted }}
                            </div>
                            <div
                                v-if="invoice.exchange_rate"
                                class="text-xs text-muted-foreground"
                                data-test="invoice-exchange-rate"
                            >
                                {{
                                    t('invoicing::invoicing.currency.applied', {
                                        currency: invoice.currency,
                                        rate: invoice.exchange_rate,
                                        date: invoice.exchange_rate_date ?? '',
                                    })
                                }}
                                ·
                                {{
                                    t(
                                        'invoicing::invoicing.currency.source_value',
                                        {
                                            source: rateSource(invoice),
                                        },
                                    )
                                }}
                            </div>
                            <div
                                v-if="invoice.tax_total_tax_currency_formatted"
                                class="text-xs text-muted-foreground"
                                data-test="invoice-vat-tax-currency"
                            >
                                {{
                                    t(
                                        'invoicing::invoicing.currency.vat_in_tax_currency',
                                        {
                                            amount: invoice.tax_total_tax_currency_formatted,
                                        },
                                    )
                                }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <div
                                v-for="line in invoice.lines"
                                :key="line.id"
                                class="text-xs"
                            >
                                {{ formatQuantity(line.quantity) }} ×
                                {{ line.description }} —
                                {{ line.gross_total_formatted }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-if="invoice.has_pdf"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <a
                                        :href="`/app/invoicing/${invoice.id}/pdf`"
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        {{ t('invoicing::invoicing.form.pdf') }}
                                    </a>
                                </Button>
                                <Button
                                    v-if="
                                        deliveryEmailEnabled &&
                                        invoice.status === 'issued' &&
                                        invoice.has_pdf
                                    "
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    data-test="invoice-email"
                                    @click="deliveryInvoice = invoice"
                                >
                                    {{ t('invoicing::delivery.ui.action') }}
                                </Button>
                                <Button
                                    v-if="invoice.tax_reporting?.can_retry"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    data-test="tax-report-retry"
                                    @click="retryTaxReport(invoice)"
                                >
                                    {{
                                        t(
                                            'invoicing::invoicing.tax_reporting.retry',
                                        )
                                    }}
                                </Button>
                                <template v-if="canManage || canIssue">
                                    <Button
                                        v-if="
                                            canIssue &&
                                            invoice.status === 'uncertain'
                                        "
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="reconcileInvoice(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.reconcile',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            canIssue &&
                                            invoice.status === 'draft'
                                        "
                                        type="button"
                                        size="sm"
                                        @click="issueInvoice(invoice)"
                                    >
                                        {{
                                            t('invoicing::invoicing.form.issue')
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            canIssue &&
                                            invoice.status === 'issued' &&
                                            invoice.invoice_type !== 'storno'
                                        "
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startModification(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.modification',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            canIssue &&
                                            invoice.status === 'issued' &&
                                            invoice.invoice_type !== 'storno'
                                        "
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="createStorno(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.storno',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            canManage &&
                                            invoice.status === 'draft'
                                        "
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(invoice)"
                                    >
                                        {{
                                            t('invoicing::invoicing.form.edit')
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            canManage &&
                                            invoice.status === 'draft'
                                        "
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeInvoice(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.delete',
                                            )
                                        }}
                                    </Button>
                                </template>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="invoices.length === 0">
                        <TableCell
                            colspan="5"
                            class="text-center text-muted-foreground"
                        >
                            {{
                                filters.search || filters.status
                                    ? t('invoicing::invoicing.list.no_results')
                                    : t('invoicing::invoicing.empty')
                            }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <InvoiceDeliveryDialog
            v-if="deliveryEmailEnabled"
            :invoice-id="deliveryInvoice?.id ?? null"
            :invoice-number="
                deliveryInvoice?.invoice_number ??
                String(deliveryInvoice?.id ?? '')
            "
            :can-send="canSend"
            @close="deliveryInvoice = null"
        />

        <nav
            v-if="pagination.last_page > 1"
            class="flex items-center justify-between gap-2 text-sm"
            :aria-label="t('invoicing::invoicing.list.pagination')"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="pagination.page <= 1"
                @click="loadList(pagination.page - 1)"
            >
                {{ t('invoicing::invoicing.list.previous') }}
            </Button>
            <span class="text-muted-foreground">
                {{
                    t('invoicing::invoicing.list.page_of', {
                        page: pagination.page,
                        last: pagination.last_page,
                        total: pagination.total,
                    })
                }}
            </span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="pagination.page >= pagination.last_page"
                @click="loadList(pagination.page + 1)"
            >
                {{ t('invoicing::invoicing.list.next') }}
            </Button>
        </nav>
    </PageContainer>
</template>
