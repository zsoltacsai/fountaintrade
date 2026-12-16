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
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

type Totals = {
    count: number;
    net_total: number;
    vat_total: number;
    gross_total: number;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    other_currencies: Record<string, number>;
};

type SalesReport = Totals & {
    returns_count: number;
    returns_gross_total_formatted: string;
    turnover_gross_total_formatted: string;
    daily: Array<
        Totals & {
            date: string;
            returns_count: number;
            returns_gross_total_formatted: string;
            turnover_gross_total_formatted: string;
        }
    >;
    top_products: Array<{
        description: string;
        quantity: string;
        net_total: number;
        gross_total: number;
        net_total_formatted: string;
        gross_total_formatted: string;
    }>;
};

type PurchaseReport = Totals & {
    rows: Array<{
        id: number;
        supplier_name: string | null;
        received_at: string;
        net_total_formatted: string;
        vat_total_formatted: string;
        gross_total_formatted: string;
    }>;
};

type StockRow = {
    location_id: number;
    location_name: string;
    sku: string | null;
    product_name: string | null;
    quantity: string;
};

const props = defineProps<{
    period: { from: string; to: string };
    currency: string;
    sales: SalesReport;
    purchases: PurchaseReport;
    invoices: Totals & {
        storno_count: number;
        storno_gross_total_formatted: string;
    };
    stock: StockRow[];
    canExport: boolean;
}>();

const { t, formatQuantity } = useI18n();

const otherCurrencyList = (counts: Record<string, number>): string =>
    Object.entries(counts)
        .map(([currency, count]) => `${currency} (${count})`)
        .join(', ');

const from = ref(props.period.from);
const to = ref(props.period.to);

const applyPeriod = (): void => {
    router.get(
        '/app/reports',
        { from: from.value, to: to.value },
        { preserveState: true, preserveScroll: true },
    );
};

const exportUrl = (report: 'sales' | 'purchases' | 'stock'): string =>
    '/app/reports/export/' +
    report +
    '?from=' +
    encodeURIComponent(props.period.from) +
    '&to=' +
    encodeURIComponent(props.period.to);

const exportLinks = computed<
    Array<{ report: 'sales' | 'purchases' | 'stock'; label: string }>
>(() => [
    { report: 'sales', label: t('reports::reports.export.sales') },
    { report: 'purchases', label: t('reports::reports.export.purchases') },
    { report: 'stock', label: t('reports::reports.export.stock') },
]);
</script>

<template>
    <Head :title="t('reports::reports.title')" />

    <PageContainer>
        <Heading
            :title="t('reports::reports.title')"
            :description="t('reports::reports.description')"
        />

        <ActionLinkBar>
            <ActionLink href="/app/reports/help">
                {{ t('reports::reports.help.nav') }}
            </ActionLink>
        </ActionLinkBar>

        <PageSection as="div" class="flex flex-col gap-4">
            <form
                class="flex flex-col gap-3 sm:flex-row sm:items-end"
                @submit.prevent="applyPeriod"
            >
                <div class="grid gap-2">
                    <Label for="report-from">{{
                        t('reports::reports.period.from')
                    }}</Label>
                    <Input id="report-from" v-model="from" type="date" />
                </div>
                <div class="grid gap-2">
                    <Label for="report-to">{{
                        t('reports::reports.period.to')
                    }}</Label>
                    <Input id="report-to" v-model="to" type="date" />
                </div>
                <Button type="submit">
                    {{ t('reports::reports.period.apply') }}
                </Button>
                <p class="text-xs text-muted-foreground sm:ml-auto">
                    {{ t('reports::reports.period.default_note') }}
                </p>
            </form>
        </PageSection>

        <div class="grid gap-4 md:grid-cols-3">
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('reports::reports.summary.sales') }}
                </p>
                <p class="text-kpi">
                    {{ sales.gross_total_formatted }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ sales.count }} · {{ t('reports::reports.labels.net') }}:
                    {{ sales.net_total_formatted }} ·
                    {{ t('reports::reports.labels.vat') }}:
                    {{ sales.vat_total_formatted }}
                </p>
                <p
                    class="text-xs text-muted-foreground"
                    data-test="sales-returns"
                >
                    {{ t('reports::reports.labels.returns') }}:
                    {{ sales.returns_gross_total_formatted }}
                    ({{ sales.returns_count }}) ·
                    {{ t('reports::reports.labels.turnover') }}:
                    {{ sales.turnover_gross_total_formatted }}
                </p>
                <p
                    v-if="otherCurrencyList(sales.other_currencies)"
                    class="text-xs text-amber-600"
                    data-test="other-currencies"
                >
                    {{
                        t('reports::reports.labels.other_currencies', {
                            list: otherCurrencyList(sales.other_currencies),
                        })
                    }}
                </p>
            </PageSection>
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('reports::reports.summary.purchases') }}
                </p>
                <p class="text-kpi">
                    {{ purchases.gross_total_formatted }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ purchases.count }} ·
                    {{ t('reports::reports.labels.net') }}:
                    {{ purchases.net_total_formatted }} ·
                    {{ t('reports::reports.labels.vat') }}:
                    {{ purchases.vat_total_formatted }}
                </p>
                <p
                    v-if="otherCurrencyList(purchases.other_currencies)"
                    class="text-xs text-amber-600"
                    data-test="other-currencies"
                >
                    {{
                        t('reports::reports.labels.other_currencies', {
                            list: otherCurrencyList(purchases.other_currencies),
                        })
                    }}
                </p>
            </PageSection>
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('reports::reports.summary.invoices') }}
                </p>
                <p class="text-kpi">
                    {{ invoices.gross_total_formatted }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ invoices.count }} ·
                    {{ t('reports::reports.labels.net') }}:
                    {{ invoices.net_total_formatted }} ·
                    {{ t('reports::reports.labels.vat') }}:
                    {{ invoices.vat_total_formatted }}
                </p>
                <p
                    v-if="invoices.storno_count > 0"
                    class="text-xs text-muted-foreground"
                >
                    {{ t('reports::reports.summary.invoices_storno') }}:
                    {{ invoices.storno_count }} ·
                    {{ invoices.storno_gross_total_formatted }}
                </p>
                <p
                    v-if="otherCurrencyList(invoices.other_currencies)"
                    class="text-xs text-amber-600"
                    data-test="other-currencies"
                >
                    {{
                        t('reports::reports.labels.other_currencies', {
                            list: otherCurrencyList(invoices.other_currencies),
                        })
                    }}
                </p>
            </PageSection>
        </div>

        <div v-if="canExport" class="flex flex-wrap items-end gap-3">
            <p class="w-full text-sm font-medium">
                {{ t('reports::reports.export.title') }}
            </p>
            <ActionLinkBar
                class="w-full"
                :label="t('reports::reports.export.title')"
            >
                <ActionLink
                    v-for="link in exportLinks"
                    :key="link.report"
                    :href="exportUrl(link.report)"
                    native
                >
                    {{ link.label }}
                </ActionLink>
            </ActionLinkBar>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('reports::reports.sales.daily_title') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.date') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.count') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.net') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.vat') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.gross') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.returns') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.turnover') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="day in sales.daily" :key="day.date">
                            <TableCell class="font-mono text-xs">
                                {{ day.date }}
                            </TableCell>
                            <TableCell>{{ day.count }}</TableCell>
                            <TableCell>
                                {{ day.net_total_formatted }}
                            </TableCell>
                            <TableCell>
                                {{ day.vat_total_formatted }}
                            </TableCell>
                            <TableCell class="font-medium">
                                {{ day.gross_total_formatted }}
                            </TableCell>
                            <TableCell>
                                {{ day.returns_gross_total_formatted }}
                                ({{ day.returns_count }})
                            </TableCell>
                            <TableCell class="font-medium">
                                {{ day.turnover_gross_total_formatted }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="sales.daily.length === 0">
                            <TableCell
                                colspan="7"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('reports::reports.sales.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('reports::reports.sales.top_title') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.product') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.quantity') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.net') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.gross') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="product in sales.top_products"
                            :key="product.description"
                        >
                            <TableCell>{{ product.description }}</TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ formatQuantity(product.quantity) }}
                            </TableCell>
                            <TableCell>
                                {{ product.net_total_formatted }}
                            </TableCell>
                            <TableCell class="font-medium">
                                {{ product.gross_total_formatted }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="sales.top_products.length === 0">
                            <TableCell
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('reports::reports.sales.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('reports::reports.purchases.title') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.receipt') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.supplier') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.received_at') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.net') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.vat') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.gross') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in purchases.rows" :key="row.id">
                            <TableCell class="font-mono text-xs">{{
                                row.id
                            }}</TableCell>
                            <TableCell>{{
                                row.supplier_name ?? '–'
                            }}</TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ row.received_at }}
                            </TableCell>
                            <TableCell>
                                {{ row.net_total_formatted }}
                            </TableCell>
                            <TableCell>
                                {{ row.vat_total_formatted }}
                            </TableCell>
                            <TableCell class="font-medium">
                                {{ row.gross_total_formatted }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="purchases.rows.length === 0">
                            <TableCell
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('reports::reports.purchases.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('reports::reports.stock.title') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.location') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.sku') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.product') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('reports::reports.labels.quantity') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="row in stock"
                            :key="row.location_id + '-' + (row.sku ?? '')"
                        >
                            <TableCell>{{ row.location_name }}</TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ row.sku ?? '–' }}
                            </TableCell>
                            <TableCell>{{ row.product_name ?? '–' }}</TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ formatQuantity(row.quantity) }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="stock.length === 0">
                            <TableCell
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('reports::reports.stock.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>
    </PageContainer>
</template>
