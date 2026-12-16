<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import { index as closingsIndex } from '@/routes/pos/closings';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type VatRow = {
    vat_rate_bp: number;
    vat_rate_label: string;
    sales_gross_formatted: string;
    returns_gross_formatted: string;
    net_formatted: string;
    vat_formatted: string;
    gross_formatted: string;
};

type PaymentRow = {
    payment_method: string;
    payment_method_label: string;
    sales_count: number;
    sales_gross_formatted: string;
    returns_count: number;
    returns_gross_formatted: string;
    net_gross_formatted: string;
    net_rounding_formatted: string;
    net_settled_formatted: string;
};

type ClosingWindow = {
    timezone: string;
    legacy_utc_boundary: boolean;
    starts_at_formatted: string;
    ends_at_formatted: string;
};

type ManualLines = {
    sales_line_count: number;
    sales_gross_formatted: string;
    returns_line_count: number;
    returns_gross_formatted: string;
};

type SavedClosing = {
    id: number;
    window: ClosingWindow;
    manual_lines: ManualLines;
    closing_date: string;
    location_name: string;
    note: string | null;
    closed_at: string;
    closed_at_formatted: string;
    sales_count: number;
    returns_count: number;
    sales_gross_total_formatted: string;
    returns_gross_total_formatted: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    vat_breakdown: VatRow[];
    payment_breakdown: PaymentRow[];
    cash_summary: {
        opening_float_total_formatted: string;
        cash_sales_total_formatted: string;
        cash_out_total_formatted: string;
        expected_cash_total_formatted: string;
        counted_cash_total_formatted: string | null;
        difference_total_formatted: string | null;
    };
};

defineProps<{
    closing: SavedClosing;
}>();

const { t } = useI18n();
</script>

<template>
    <Head :title="t('pos::pos.closings.detail_title', { id: closing.id })" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="t('pos::pos.closings.detail_title', { id: closing.id })"
                :description="`${closing.closing_date} · ${closing.location_name}`"
            />
            <Link
                :href="closingsIndex.url()"
                class="text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.actions.back_to_closings') }}
            </Link>
        </div>

        <p class="text-sm text-muted-foreground">
            {{
                t(
                    closing.window.legacy_utc_boundary
                        ? 'pos::pos.closings.window_legacy'
                        : 'pos::pos.closings.window',
                    {
                        from: closing.window.starts_at_formatted,
                        to: closing.window.ends_at_formatted,
                        timezone: closing.window.timezone,
                    },
                )
            }}
        </p>

        <div class="grid gap-4 sm:grid-cols-3">
            <PageSection as="div">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.sales_summary') }}
                </div>
                <div class="mt-1 text-kpi">
                    {{ closing.sales_gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{
                        t('pos::pos.closings.transactions_count', {
                            count: closing.sales_count,
                        })
                    }}
                </div>
            </PageSection>
            <PageSection as="div">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.returns_summary') }}
                </div>
                <div class="mt-1 text-kpi">
                    {{ closing.returns_gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{
                        t('pos::pos.closings.transactions_count', {
                            count: closing.returns_count,
                        })
                    }}
                </div>
            </PageSection>
            <PageSection as="div">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.net_closing_summary') }}
                </div>
                <div class="mt-1 text-kpi">
                    {{ closing.gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{ t('pos::pos.totals.net') }}:
                    {{ closing.net_total_formatted }} ·
                    {{ t('pos::pos.totals.vat') }}:
                    {{ closing.vat_total_formatted }}
                </div>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('pos::pos.closings.vat_breakdown_title') }}
            </h2>
            <PageSection as="div" flush class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.vat_rate') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_gross')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.net') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.vat') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.gross') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in closing.vat_breakdown"
                            :key="row.vat_rate_bp"
                            class="border-t border-border"
                        >
                            <td class="p-3 font-medium">
                                {{ row.vat_rate_label }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.net_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.vat_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.gross_formatted }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </PageSection>
        </div>

        <div
            v-if="
                closing.manual_lines.sales_line_count > 0 ||
                closing.manual_lines.returns_line_count > 0
            "
            class="flex flex-col gap-3"
        >
            <h2 class="text-section-title">
                {{ t('pos::pos.closings.manual_title') }}
            </h2>
            <PageSection as="div" class="grid gap-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.closings.manual_sales') }}
                    </p>
                    <p class="text-lg font-semibold">
                        {{ closing.manual_lines.sales_gross_formatted }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                closing.manual_lines.sales_line_count === 1
                                    ? 'pos::pos.closings.manual_count_one'
                                    : 'pos::pos.closings.manual_count_other',
                                {
                                    count: closing.manual_lines
                                        .sales_line_count,
                                },
                            )
                        }}
                    </p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.closings.manual_returns') }}
                    </p>
                    <p class="text-lg font-semibold">
                        {{ closing.manual_lines.returns_gross_formatted }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                closing.manual_lines.returns_line_count === 1
                                    ? 'pos::pos.closings.manual_count_one'
                                    : 'pos::pos.closings.manual_count_other',
                                {
                                    count: closing.manual_lines
                                        .returns_line_count,
                                },
                            )
                        }}
                    </p>
                </div>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('pos::pos.closings.payment_breakdown_title') }}
            </h2>
            <PageSection as="div" flush class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{
                                    t(
                                        'pos::pos.closings.columns.payment_method',
                                    )
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_count') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_count')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_gross')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.rounding') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.settled') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in closing.payment_breakdown"
                            :key="row.payment_method"
                            class="border-t border-border"
                        >
                            <td class="p-3 font-medium">
                                {{ row.payment_method_label }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_count }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_count }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_gross_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.net_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.net_rounding_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.net_settled_formatted }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </PageSection>
        </div>

        <PageSection as="div" class="grid gap-3 sm:grid-cols-4">
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.cash_metrics.opening_float') }}
                </div>
                <div class="font-medium">
                    {{ closing.cash_summary.opening_float_total_formatted }}
                </div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.cash_metrics.cash_sales') }}
                </div>
                <div class="font-medium">
                    {{ closing.cash_summary.cash_sales_total_formatted }}
                </div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.cash_metrics.cash_out') }}
                </div>
                <div class="font-medium">
                    {{ closing.cash_summary.cash_out_total_formatted }}
                </div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.cash_metrics.expected_cash') }}
                </div>
                <div class="font-medium">
                    {{ closing.cash_summary.expected_cash_total_formatted }}
                </div>
            </div>
        </PageSection>
    </PageContainer>
</template>
