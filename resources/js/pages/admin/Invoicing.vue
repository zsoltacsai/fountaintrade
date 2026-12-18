<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';

type Duration = { samples: number; median: number | null; p95: number | null };

type NavOperation = {
    operation: string;
    total: number;
    failed: number;
    error_rate_percent: number | null;
};

type Metrics = {
    window_hours: number;
    tax_reports: {
        pending: number;
        oldest_pending_age_seconds: number | null;
        rejected: number;
        halted: number;
        blocked_tenants: number;
    };
    issue_to_accepted_seconds: Duration;
    pdf: {
        pending: number;
        oldest_pending_age_seconds: number | null;
        alert_after_seconds: number;
        completion_seconds: Duration;
    };
    nav: { breaker_open: boolean; operations: NavOperation[] };
    delivery: {
        handed_over: number;
        delivered: number;
        bounced: number;
        complained: number;
        bounce_rate_percent: number | null;
    };
};

type TenantRow = {
    tenant_id: number;
    tenant: string;
    pending: number;
    rejected: number;
    halted: number;
    oldest_pending_age_seconds: number | null;
    issuance_blocked: boolean;
};

type Outage = {
    environment: string;
    scope: string;
    tenant_id: number | null;
    tenant: string;
    started_at: string;
};

type DeliveryTenant = {
    tenant_id: number;
    tenant: string;
    handed_over: number;
    bounced: number;
    complained: number;
};

const props = defineProps<{
    metrics: Metrics;
    tenants: TenantRow[];
    outages: Outage[];
    delivery_tenants: DeliveryTenant[];
}>();

const { t, formatDateTime } = useI18n();

function duration(seconds: number | null): string {
    if (seconds === null) {
        return '-';
    }

    if (seconds < 60) {
        return `${seconds} s`;
    }

    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)} min ${seconds % 60} s`;
    }

    return `${Math.floor(seconds / 3600)} h ${Math.floor((seconds % 3600) / 60)} min`;
}

function percent(value: number | null): string {
    return value === null ? '-' : `${value} %`;
}

function tenantLabel(name: string, id: number | null): string {
    return name === '' ? `#${id ?? '-'}` : `${name} (#${id ?? '-'})`;
}

function pdfStale(): boolean {
    const age = props.metrics.pdf.oldest_pending_age_seconds;

    return age !== null && age >= props.metrics.pdf.alert_after_seconds;
}
</script>

<template>
    <Head :title="t('admin.invoicing.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('admin.invoicing.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t('admin.invoicing.description', {
                            hours: metrics.window_hours,
                        })
                    }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <PageSection>
                <h2 class="text-sm font-semibold">
                    {{ t('admin.invoicing.reports.title') }}
                </h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.pending') }}
                        </dt>
                        <dd
                            data-test="reports-pending"
                            class="font-mono text-xs"
                        >
                            {{ metrics.tax_reports.pending }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.oldest') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                duration(
                                    metrics.tax_reports
                                        .oldest_pending_age_seconds,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.rejected') }}
                        </dt>
                        <dd
                            data-test="reports-rejected"
                            class="font-mono text-xs"
                        >
                            {{ metrics.tax_reports.rejected }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.halted') }}
                        </dt>
                        <dd
                            data-test="reports-halted"
                            class="font-mono text-xs"
                        >
                            {{ metrics.tax_reports.halted }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.blocked') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ metrics.tax_reports.blocked_tenants }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.median') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                duration(
                                    metrics.issue_to_accepted_seconds.median,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.reports.p95') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                duration(metrics.issue_to_accepted_seconds.p95)
                            }}
                        </dd>
                    </div>
                </dl>
            </PageSection>

            <PageSection>
                <h2 class="text-sm font-semibold">
                    {{ t('admin.invoicing.pdf.title') }}
                </h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.pdf.pending') }}
                        </dt>
                        <dd data-test="pdf-pending" class="font-mono text-xs">
                            {{ metrics.pdf.pending }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.pdf.oldest') }}
                        </dt>
                        <dd
                            :class="
                                pdfStale()
                                    ? 'font-mono text-xs text-red-600'
                                    : 'font-mono text-xs'
                            "
                        >
                            {{
                                duration(metrics.pdf.oldest_pending_age_seconds)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.pdf.median') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                duration(metrics.pdf.completion_seconds.median)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.pdf.p95') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ duration(metrics.pdf.completion_seconds.p95) }}
                        </dd>
                    </div>
                </dl>
            </PageSection>

            <PageSection>
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-sm font-semibold">
                        {{ t('admin.invoicing.nav.title') }}
                    </h2>
                    <span
                        data-test="breaker"
                        :class="
                            metrics.nav.breaker_open
                                ? 'text-xs font-semibold text-red-600'
                                : 'text-xs text-emerald-600'
                        "
                    >
                        {{
                            metrics.nav.breaker_open
                                ? t('admin.invoicing.nav.open')
                                : t('admin.invoicing.nav.closed')
                        }}
                    </span>
                </div>
                <p
                    v-if="metrics.nav.operations.length === 0"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    {{ t('admin.invoicing.nav.empty') }}
                </p>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('admin.invoicing.nav.operation') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.nav.total') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.nav.failed') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.nav.rate') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="operation in metrics.nav.operations"
                            :key="operation.operation"
                        >
                            <TableCell class="font-mono text-xs">
                                {{ operation.operation }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ operation.total }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ operation.failed }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ percent(operation.error_rate_percent) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <h3 class="mt-4 text-xs font-semibold">
                    {{ t('admin.invoicing.nav.outages') }}
                </h3>
                <p
                    v-if="outages.length === 0"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ t('admin.invoicing.nav.no_outages') }}
                </p>
                <ul v-else class="mt-1 space-y-1 text-sm">
                    <li
                        v-for="outage in outages"
                        :key="`${outage.environment}-${outage.scope}-${outage.tenant_id}`"
                        data-test="outage"
                    >
                        <span class="font-mono text-xs">
                            {{ outage.environment }}
                        </span>
                        ·
                        {{
                            outage.scope === 'platform'
                                ? t('admin.invoicing.nav.platform')
                                : tenantLabel(outage.tenant, outage.tenant_id)
                        }}
                        · {{ formatDateTime(outage.started_at) }}
                    </li>
                </ul>
            </PageSection>

            <PageSection>
                <h2 class="text-sm font-semibold">
                    {{ t('admin.invoicing.delivery.title') }}
                </h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.delivery.handed_over') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ metrics.delivery.handed_over }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.delivery.bounced') }}
                        </dt>
                        <dd
                            data-test="delivery-bounced"
                            class="font-mono text-xs"
                        >
                            {{ metrics.delivery.bounced }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.delivery.complained') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ metrics.delivery.complained }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.invoicing.delivery.rate') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ percent(metrics.delivery.bounce_rate_percent) }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="delivery_tenants.length === 0"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ t('admin.invoicing.delivery.empty') }}
                </p>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('admin.invoicing.queue.tenant') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.delivery.handed_over') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.delivery.bounced') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.invoicing.delivery.complained') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="row in delivery_tenants"
                            :key="row.tenant_id"
                        >
                            <TableCell>
                                {{ tenantLabel(row.tenant, row.tenant_id) }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ row.handed_over }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ row.bounced }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ row.complained }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </div>

        <PageSection>
            <h2 class="text-sm font-semibold">
                {{ t('admin.invoicing.queue.title') }}
            </h2>
            <p
                v-if="tenants.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.invoicing.queue.empty') }}
            </p>
            <Table v-else>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('admin.invoicing.queue.tenant') }}
                        </TableHead>
                        <TableHead class="text-right">
                            {{ t('admin.invoicing.queue.pending') }}
                        </TableHead>
                        <TableHead class="text-right">
                            {{ t('admin.invoicing.queue.oldest') }}
                        </TableHead>
                        <TableHead class="text-right">
                            {{ t('admin.invoicing.queue.rejected') }}
                        </TableHead>
                        <TableHead class="text-right">
                            {{ t('admin.invoicing.queue.halted') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.invoicing.queue.blocked') }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="row in tenants"
                        :key="row.tenant_id"
                        data-test="queue-row"
                    >
                        <TableCell>
                            {{ tenantLabel(row.tenant, row.tenant_id) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ row.pending }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ duration(row.oldest_pending_age_seconds) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ row.rejected }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ row.halted }}
                        </TableCell>
                        <TableCell>
                            {{
                                row.issuance_blocked
                                    ? t('admin.invoicing.queue.blocked_yes')
                                    : '-'
                            }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
