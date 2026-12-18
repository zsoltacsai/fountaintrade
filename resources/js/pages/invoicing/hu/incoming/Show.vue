<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageHeader from '@/components/PageHeader.vue';
import PageSection from '@/components/PageSection.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';
import {
    categoryLabelKeys,
    operationLabelKeys,
    paymentMethodLabelKeys,
    toMoney,
    vatLabelKeys,
    vatRatePercent,
} from '@/lib/incomingInvoices';
import type { IncomingInvoiceDetail } from '@/lib/incomingInvoices';

const props = defineProps<{
    invoice: IncomingInvoiceDetail;
    index_url: string;
}>();

const { t, formatCurrency, formatDate, formatDateTime, formatQuantity } =
    useI18n();

const none = computed(() => t('invoicing-hu::incoming.detail.no_value'));

function money(minor: number | null): string {
    const value = toMoney(
        minor,
        props.invoice.currency_code,
        props.invoice.fraction_digits,
    );

    return value === null ? none.value : formatCurrency(value);
}

function date(value: string | null): string {
    return value === null ? none.value : formatDate(value);
}

function rate(basisPoints: number | null, label: string | null): string {
    if (basisPoints !== null) {
        return vatRatePercent(basisPoints);
    }

    return label !== null && vatLabelKeys[label] !== undefined
        ? t(vatLabelKeys[label])
        : none.value;
}

const paymentMethod = computed(() => {
    const method = props.invoice.payment_method;

    if (method === null) {
        return none.value;
    }

    return paymentMethodLabelKeys[method] === undefined
        ? method
        : t(paymentMethodLabelKeys[method]);
});

const operation = computed(() => {
    const key = props.invoice.nav_operation.toUpperCase();

    return operationLabelKeys[key] === undefined
        ? props.invoice.nav_operation
        : t(operationLabelKeys[key]);
});

const hasLines = computed(() => props.invoice.lines.length > 0);
</script>

<template>
    <Head
        :title="
            t('invoicing-hu::incoming.detail.title', {
                number: invoice.invoice_number,
            })
        "
    />

    <PageContainer width="5xl">
        <PageHeader
            :title="
                t('invoicing-hu::incoming.detail.title', {
                    number: invoice.invoice_number,
                })
            "
        >
            <template #meta>
                <div class="flex flex-wrap gap-1">
                    <StatusBadge
                        v-if="invoice.category !== 'normal'"
                        tone="warning"
                    >
                        {{ t(categoryLabelKeys[invoice.category]) }}
                    </StatusBadge>
                </div>
            </template>
            <template #actions>
                <ActionLink :href="index_url" :icon="ArrowLeft">
                    {{ t('invoicing-hu::incoming.page.back') }}
                </ActionLink>
            </template>
        </PageHeader>

        <PageSection
            v-if="invoice.unreadable_reason"
            class="text-sm"
            role="alert"
            data-test="detail-unreadable"
        >
            {{
                t('invoicing-hu::incoming.detail.unreadable', {
                    reason: invoice.unreadable_reason,
                })
            }}
        </PageSection>
        <PageSection
            v-else-if="!invoice.has_details"
            class="text-sm"
            role="status"
            data-test="detail-pending"
        >
            {{ t('invoicing-hu::incoming.detail.pending') }}
        </PageSection>

        <PageSection class="grid gap-3" data-test="detail-header">
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.header') }}
            </h2>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.number') }}
                    </dt>
                    <dd class="font-mono">{{ invoice.invoice_number }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.issue_date') }}
                    </dt>
                    <dd>{{ date(invoice.issue_date) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.delivery_date') }}
                    </dt>
                    <dd>{{ date(invoice.delivery_date) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.payment_date') }}
                    </dt>
                    <dd>{{ date(invoice.payment_date) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.payment_method') }}
                    </dt>
                    <dd>{{ paymentMethod }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.currency') }}
                    </dt>
                    <dd>{{ invoice.currency_code }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.category') }}
                    </dt>
                    <dd>{{ t(categoryLabelKeys[invoice.category]) }}</dd>
                </div>
                <div v-if="invoice.original_invoice_number">
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.original') }}
                    </dt>
                    <dd class="font-mono" data-test="detail-original">
                        {{ invoice.original_invoice_number }}
                        <span
                            v-if="invoice.modification_index !== null"
                            class="font-sans text-muted-foreground"
                        >
                            ({{
                                t(
                                    'invoicing-hu::incoming.detail.modification_index',
                                )
                            }}: {{ invoice.modification_index }})
                        </span>
                    </dd>
                </div>
            </dl>
        </PageSection>

        <PageSection class="grid gap-3" data-test="detail-supplier">
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.supplier') }}
            </h2>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.supplier_name') }}
                    </dt>
                    <dd>{{ invoice.supplier_name ?? none }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{
                            t(
                                'invoicing-hu::incoming.detail.supplier_tax_number',
                            )
                        }}
                    </dt>
                    <dd class="font-mono">{{ invoice.supplier_tax_number }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-muted-foreground">
                        {{
                            t('invoicing-hu::incoming.detail.supplier_address')
                        }}
                    </dt>
                    <dd>{{ invoice.supplier_address ?? none }}</dd>
                </div>
            </dl>
        </PageSection>

        <PageSection v-if="hasLines" as="div" flush data-test="detail-lines">
            <h2 class="px-4 pt-4 text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.lines') }}
            </h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>#</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.detail.line_description')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.detail.line_quantity')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.detail.line_vat_rate')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.net')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.vat')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.gross')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="line in invoice.lines"
                        :key="line.line_number"
                    >
                        <TableCell>{{ line.line_number }}</TableCell>
                        <TableCell>{{ line.description }}</TableCell>
                        <TableCell class="text-right">
                            {{
                                line.quantity === null
                                    ? none
                                    : formatQuantity(line.quantity)
                            }}
                            <span
                                v-if="line.unit"
                                class="text-muted-foreground"
                            >
                                {{ line.unit }}
                            </span>
                        </TableCell>
                        <TableCell>{{
                            rate(line.vat_rate_bp, line.vat_label)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(line.net_minor)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(line.vat_minor)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(line.gross_minor)
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <PageSection
            v-if="invoice.vat_summary.length > 0"
            as="div"
            flush
            data-test="detail-vat-summary"
        >
            <h2 class="px-4 pt-4 text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.vat_summary') }}
            </h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('invoicing-hu::incoming.detail.line_vat_rate')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.net')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.vat')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.gross')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="(row, index) in invoice.vat_summary"
                        :key="index"
                    >
                        <TableCell>{{
                            rate(row.vat_rate_bp, row.vat_label)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(row.net_minor)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(row.vat_minor)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            money(row.gross_minor)
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <PageSection class="grid gap-2 text-sm" data-test="detail-totals">
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.totals') }}
            </h2>
            <div class="flex justify-between">
                <span class="text-muted-foreground">{{
                    t('invoicing-hu::incoming.columns.net')
                }}</span>
                <span>{{ money(invoice.net_minor) }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">{{
                    t('invoicing-hu::incoming.columns.vat')
                }}</span>
                <span>{{ money(invoice.vat_minor) }}</span>
            </div>
            <div class="flex justify-between font-semibold">
                <span>{{ t('invoicing-hu::incoming.columns.gross') }}</span>
                <span>{{ money(invoice.gross_minor) }}</span>
            </div>
        </PageSection>

        <PageSection class="grid gap-3" data-test="detail-nav">
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.detail.nav') }}
            </h2>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.nav_operation') }}
                    </dt>
                    <dd>{{ operation }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.nav_transaction') }}
                    </dt>
                    <dd class="font-mono">
                        {{ invoice.nav_transaction_id ?? none }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.nav_inserted') }}
                    </dt>
                    <dd>
                        {{
                            invoice.nav_inserted_at === null
                                ? none
                                : formatDateTime(invoice.nav_inserted_at)
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('invoicing-hu::incoming.detail.fetched') }}
                    </dt>
                    <dd>{{ formatDateTime(invoice.fetched_at) }}</dd>
                </div>
            </dl>
        </PageSection>
    </PageContainer>
</template>
