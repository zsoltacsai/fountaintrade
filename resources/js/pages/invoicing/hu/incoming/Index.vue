<script setup lang="ts">
import { Head, router, useHttp } from '@inertiajs/vue3';
import { RefreshCw } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import EmptyState from '@/components/EmptyState.vue';
import IncomingInvoiceGuide from '@/components/invoicing/IncomingInvoiceGuide.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageHeader from '@/components/PageHeader.vue';
import PageSection from '@/components/PageSection.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    failedRunMessage,
    incomingSyncState,
    runStatusLabelKeys,
    toMoney,
} from '@/lib/incomingInvoices';
import type {
    IncomingInvoiceSummary,
    IncomingSetupIssue,
    IncomingSyncStatus,
} from '@/lib/incomingInvoices';

const BASE = '/app/invoicing/hu/incoming-invoices';

const props = defineProps<{
    invoices: {
        data: IncomingInvoiceSummary[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
        };
    };
    filters: {
        q: string;
        issued_from: string;
        issued_to: string;
        category: string;
    };
    status: IncomingSyncStatus;
    setup_issue: IncomingSetupIssue;
    can_sync: boolean;
    keys_url: string;
}>();

const { t, formatCurrency, formatDate, formatDateTime } = useI18n();

const search = ref(props.filters.q);
const issuedFrom = ref(props.filters.issued_from);
const issuedTo = ref(props.filters.issued_to);
const category = ref(props.filters.category);
const filtered = computed(
    () =>
        props.filters.q !== '' ||
        props.filters.issued_from !== '' ||
        props.filters.issued_to !== '' ||
        props.filters.category !== '',
);

const state = computed(() =>
    incomingSyncState(props.status, props.setup_issue),
);
const failedMessage = computed(() => failedRunMessage(props.status));
const banner = computed<{ title: string; body: string | null } | null>(() => {
    switch (state.value) {
        case 'credentials_missing':
            return {
                title: t(
                    'invoicing-hu::incoming.states.credentials_missing.title',
                ),
                body: t(
                    'invoicing-hu::incoming.states.credentials_missing.body',
                ),
            };
        case 'environment_unavailable':
            return {
                title: t(
                    'invoicing-hu::incoming.states.environment_unavailable.title',
                ),
                body: t(
                    'invoicing-hu::incoming.states.environment_unavailable.body',
                ),
            };
        case 'missing_right':
            return {
                title: t('invoicing-hu::incoming.states.missing_right.title'),
                body: t('invoicing-hu::incoming.states.missing_right.body'),
            };
        case 'failed':
            return {
                title: t('invoicing-hu::incoming.states.failed.title'),
                body: failedMessage.value,
            };
        case 'running':
            return {
                title: t('invoicing-hu::incoming.states.running.title'),
                body: t('invoicing-hu::incoming.states.running.body'),
            };
        default:
            return null;
    }
});
const environmentLabel = computed(() =>
    props.status.environment === 'production'
        ? t('invoicing-hu::incoming.environment.production')
        : t('invoicing-hu::incoming.environment.test'),
);
const showGuide = computed(
    () => state.value === 'missing_right' || state.value === 'never',
);

const http = useHttp<Record<string, never>, { queued: boolean }>({});
const syncError = ref<string | null>(null);
const queued = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
let ticks = 0;

function load(page: number, overrides: Record<string, string> = {}): void {
    const query: Record<string, string | number | undefined> = {
        q: search.value || undefined,
        issued_from: issuedFrom.value || undefined,
        issued_to: issuedTo.value || undefined,
        category: category.value || undefined,
        page: page > 1 ? page : undefined,
        ...overrides,
    };

    router.get(BASE, query, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function resetFilters(): void {
    search.value = '';
    issuedFrom.value = '';
    issuedTo.value = '';
    category.value = '';
    load(1);
}

function stopPolling(): void {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

function startPolling(): void {
    stopPolling();
    ticks = 0;
    timer = setInterval(() => {
        ticks += 1;

        if (ticks > 40) {
            stopPolling();
            queued.value = false;

            return;
        }

        router.reload({
            only: ['status', 'invoices'],
            onSuccess: () => {
                if (state.value !== 'running') {
                    queued.value = false;
                    stopPolling();
                }
            },
        });
    }, 5000);
}

async function syncNow(): Promise<void> {
    syncError.value = null;

    try {
        await http.post(`${BASE}/sync`);
        queued.value = true;
        startPolling();
    } catch {
        syncError.value =
            http.errors.sync ??
            Object.values(http.errors)[0] ??
            t('ui.error.description');
    }
}

watch(
    state,
    (next) => {
        if (next === 'running' && timer === null) {
            startPolling();
        }
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);

const running = computed(() => state.value === 'running' || queued.value);

function money(
    minor: number | null,
    invoice: IncomingInvoiceSummary,
): string | null {
    const value = toMoney(
        minor,
        invoice.currency_code,
        invoice.fraction_digits,
    );

    return value === null ? null : formatCurrency(value);
}
</script>

<template>
    <Head :title="t('invoicing-hu::incoming.page.title')" />

    <PageContainer>
        <PageHeader
            :title="t('invoicing-hu::incoming.page.title')"
            :description="t('invoicing-hu::incoming.page.description')"
        >
            <template #actions>
                <Button
                    v-if="can_sync && setup_issue === null"
                    type="button"
                    :disabled="running || http.processing"
                    data-test="incoming-sync"
                    @click="syncNow"
                >
                    <RefreshCw aria-hidden="true" />
                    {{
                        running
                            ? t('invoicing-hu::incoming.page.syncing')
                            : t('invoicing-hu::incoming.page.sync_now')
                    }}
                </Button>
            </template>
        </PageHeader>

        <PageSection class="grid gap-2 text-sm" data-test="incoming-status">
            <p class="font-medium">
                {{ environmentLabel }}
            </p>
            <p v-if="status.last_ok_at">
                {{
                    t('invoicing-hu::incoming.page.last_ok', {
                        time: formatDateTime(status.last_ok_at),
                    })
                }}
            </p>
            <p v-else class="text-muted-foreground">
                {{ t('invoicing-hu::incoming.page.never') }}
            </p>
            <p class="text-muted-foreground">
                {{
                    t('invoicing-hu::incoming.page.next_start', {
                        date: formatDate(status.next_start),
                    })
                }}
            </p>
            <p class="text-muted-foreground">
                {{
                    t('invoicing-hu::incoming.page.counts', {
                        invoices: status.invoices,
                        pending: status.pending_details,
                        unreadable: status.unreadable,
                    })
                }}
            </p>
            <p v-if="queued" role="status" data-test="incoming-queued">
                {{ t('invoicing-hu::incoming.page.queued') }}
            </p>
            <p
                v-if="syncError"
                class="text-destructive"
                role="alert"
                data-test="incoming-sync-error"
            >
                {{ syncError }}
            </p>
        </PageSection>

        <PageSection
            v-if="banner !== null"
            class="grid gap-2 text-sm"
            :role="state === 'running' ? 'status' : 'alert'"
            :data-test="`state-${state}`"
        >
            <p class="font-medium">{{ banner.title }}</p>
            <p v-if="banner.body" class="text-muted-foreground">
                {{ banner.body }}
            </p>
            <div v-if="state === 'credentials_missing'">
                <ActionLink :href="keys_url" variant="default">
                    {{
                        t(
                            'invoicing-hu::incoming.states.credentials_missing.action',
                        )
                    }}
                </ActionLink>
            </div>
        </PageSection>

        <IncomingInvoiceGuide v-if="showGuide" />

        <PageSection
            as="form"
            class="flex flex-wrap items-end gap-2"
            data-test="incoming-filters"
            @submit.prevent="load(1)"
        >
            <div class="grid gap-1">
                <Label for="incoming-search">{{
                    t('invoicing-hu::incoming.filters.search')
                }}</Label>
                <Input
                    id="incoming-search"
                    v-model="search"
                    type="search"
                    maxlength="100"
                    class="w-64"
                    :placeholder="
                        t('invoicing-hu::incoming.filters.search_placeholder')
                    "
                />
            </div>
            <div class="grid gap-1">
                <Label for="incoming-from">{{
                    t('invoicing-hu::incoming.filters.issued_from')
                }}</Label>
                <Input id="incoming-from" v-model="issuedFrom" type="date" />
            </div>
            <div class="grid gap-1">
                <Label for="incoming-to">{{
                    t('invoicing-hu::incoming.filters.issued_to')
                }}</Label>
                <Input id="incoming-to" v-model="issuedTo" type="date" />
            </div>
            <div class="grid gap-1">
                <Label for="incoming-category">{{
                    t('invoicing-hu::incoming.filters.category')
                }}</Label>
                <NativeSelect
                    id="incoming-category"
                    v-model="category"
                    @change="load(1)"
                >
                    <option value="">
                        {{ t('invoicing-hu::incoming.filters.category_all') }}
                    </option>
                    <option value="normal">
                        {{ t('invoicing-hu::incoming.category.normal') }}
                    </option>
                    <option value="modify">
                        {{ t('invoicing-hu::incoming.category.modify') }}
                    </option>
                    <option value="storno">
                        {{ t('invoicing-hu::incoming.category.storno') }}
                    </option>
                </NativeSelect>
            </div>
            <Button type="submit" variant="secondary">
                {{ t('invoicing-hu::incoming.filters.apply') }}
            </Button>
            <Button
                v-if="filtered"
                type="button"
                variant="ghost"
                @click="resetFilters"
            >
                {{ t('invoicing-hu::incoming.filters.reset') }}
            </Button>
        </PageSection>

        <PageSection as="div" flush>
            <EmptyState
                v-if="invoices.data.length === 0"
                data-test="incoming-empty"
                :title="
                    filtered
                        ? t('invoicing-hu::incoming.empty.filtered_title')
                        : t('invoicing-hu::incoming.empty.title')
                "
                :description="
                    filtered
                        ? t('invoicing-hu::incoming.empty.filtered_description')
                        : t('invoicing-hu::incoming.empty.description')
                "
            />
            <Table v-else data-test="incoming-table">
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('invoicing-hu::incoming.columns.number')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.columns.supplier')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.columns.issued')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.columns.due')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            t('invoicing-hu::incoming.columns.gross')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="invoice in invoices.data"
                        :key="invoice.id"
                        class="align-top"
                    >
                        <TableCell class="font-mono text-xs">
                            <a
                                :href="`${BASE}/${invoice.id}`"
                                class="font-medium underline-offset-4 hover:underline"
                                data-test="incoming-open"
                                @click.prevent="
                                    router.get(`${BASE}/${invoice.id}`)
                                "
                            >
                                {{ invoice.invoice_number }}
                            </a>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <StatusBadge
                                    v-if="invoice.category !== 'normal'"
                                    tone="warning"
                                >
                                    {{ t(categoryLabelKeys[invoice.category]) }}
                                </StatusBadge>
                                <StatusBadge
                                    v-if="!invoice.has_details"
                                    tone="neutral"
                                >
                                    {{
                                        t(
                                            'invoicing-hu::incoming.detail.pending_badge',
                                        )
                                    }}
                                </StatusBadge>
                            </div>
                        </TableCell>
                        <TableCell>
                            <div class="font-medium">
                                {{ invoice.supplier_name ?? '–' }}
                            </div>
                            <div
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ invoice.supplier_tax_number }}
                            </div>
                        </TableCell>
                        <TableCell>{{
                            formatDate(invoice.issue_date)
                        }}</TableCell>
                        <TableCell>
                            {{
                                invoice.payment_date
                                    ? formatDate(invoice.payment_date)
                                    : '–'
                            }}
                        </TableCell>
                        <TableCell class="text-right font-medium">
                            {{ money(invoice.gross_minor, invoice) ?? '–' }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <div
            v-if="invoices.meta.last_page > 1"
            class="flex items-center justify-between text-sm"
            data-test="incoming-pagination"
        >
            <span class="text-muted-foreground">{{
                t('invoicing-hu::incoming.page.page_of', {
                    page: invoices.meta.current_page,
                    pages: invoices.meta.last_page,
                })
            }}</span>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="invoices.meta.current_page <= 1"
                    @click="load(invoices.meta.current_page - 1)"
                >
                    {{ t('invoicing-hu::incoming.page.previous') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="
                        invoices.meta.current_page >= invoices.meta.last_page
                    "
                    @click="load(invoices.meta.current_page + 1)"
                >
                    {{ t('invoicing-hu::incoming.page.next') }}
                </Button>
            </div>
        </div>

        <PageSection
            v-if="status.runs.length > 0"
            class="grid gap-2"
            data-test="incoming-runs"
        >
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.page.runs') }}
            </h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('invoicing-hu::incoming.page.runs_window')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.page.runs_result')
                        }}</TableHead>
                        <TableHead>{{
                            t('invoicing-hu::incoming.page.runs_counts')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="run in status.runs.slice(0, 5)"
                        :key="`${run.run_id}-${run.window_from}`"
                    >
                        <TableCell>
                            {{ formatDate(run.window_from) }} –
                            {{ formatDate(run.window_to) }}
                        </TableCell>
                        <TableCell>
                            {{ t(runStatusLabelKeys[run.status]) }}
                            <span
                                v-if="run.error_message"
                                class="block text-xs text-muted-foreground"
                            >
                                {{ run.error_message }}
                            </span>
                        </TableCell>
                        <TableCell>
                            {{ run.stored }} / {{ run.updated }} /
                            {{ run.failed_invoices }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
