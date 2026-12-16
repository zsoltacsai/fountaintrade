<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import {
    index as paymentsIndex,
    reprocess,
} from '@/routes/admin/billing/payments';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Status = 'received' | 'processed' | 'ignored' | 'failed';

type EventRow = {
    id: number;
    provider: string;
    type: string;
    status: Status;
    attempts: number;
    error_code: string | null;
    livemode: boolean;
    received_at: string;
    processed_at: string | null;
};

type DriftRow = {
    tenant_id: number;
    provider_status: string;
    drift: string;
    last_reconciled_at: string | null;
};

const props = defineProps<{
    provider: {
        name: string;
        available: boolean;
        mode: 'test' | 'live' | null;
        secret_configured: boolean;
    };
    checkout_enabled: boolean;
    duplicate_subscriptions: number;
    counts: Record<Status, number>;
    filters: { status: string };
    events: {
        data: EventRow[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    drift: DriftRow[];
}>();

const { t, formatDateTime } = useI18n();

const statuses: Status[] = ['received', 'processed', 'ignored', 'failed'];
const reasons = reactive<Record<number, string>>({});

function filterBy(status: string): void {
    router.get(paymentsIndex.url(), status === '' ? {} : { status }, {
        preserveState: true,
    });
}

function submitReprocess(event: EventRow): void {
    router.post(
        reprocess.url(event.id),
        { reason: reasons[event.id] ?? '' },
        {
            preserveScroll: true,
            onSuccess: () => {
                reasons[event.id] = '';
            },
        },
    );
}

function statusLabel(status: Status): string {
    switch (status) {
        case 'received':
            return t('billing::payments.admin.status.received');
        case 'processed':
            return t('billing::payments.admin.status.processed');
        case 'ignored':
            return t('billing::payments.admin.status.ignored');
        case 'failed':
            return t('billing::payments.admin.status.failed');
    }
}

function reprocessable(event: EventRow): boolean {
    return event.status === 'failed' || event.status === 'received';
}
</script>

<template>
    <Head :title="t('billing::payments.admin.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('billing::payments.admin.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('billing::payments.admin.description') }}
                </p>
            </div>
            <Link
                :href="billingIndex.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('billing::payments.admin.back') }}
            </Link>
        </div>

        <div
            v-if="duplicate_subscriptions > 0"
            class="rounded-xl border border-red-500/60 bg-red-500/10 px-4 py-3 text-sm font-medium"
            role="alert"
        >
            {{
                t('billing::payments.admin.duplicate_subscriptions', {
                    count: duplicate_subscriptions,
                })
            }}
        </div>

        <div
            v-if="provider.mode === 'test'"
            class="rounded-xl border border-amber-500/60 bg-amber-500/10 px-4 py-3 text-sm font-medium"
        >
            {{ t('billing::payments.admin.mode_test') }}
        </div>

        <PageSection class="grid gap-3 text-sm sm:grid-cols-3">
            <div>
                <div class="text-muted-foreground">
                    {{ t('billing::payments.admin.provider') }}
                </div>
                <div class="font-medium">{{ provider.name }}</div>
            </div>
            <div>
                <div class="text-muted-foreground">
                    {{ t('billing::payments.admin.mode') }}
                </div>
                <div class="font-medium">
                    {{
                        provider.mode === 'live'
                            ? t('billing::payments.admin.mode_live')
                            : provider.mode === 'test'
                              ? t('billing::payments.admin.mode_test')
                              : '–'
                    }}
                </div>
            </div>
            <ul class="flex flex-col gap-1 text-muted-foreground">
                <li v-if="!provider.available">
                    {{ t('billing::payments.admin.unavailable') }}
                </li>
                <li v-if="!provider.secret_configured">
                    {{ t('billing::payments.admin.secret_missing') }}
                </li>
                <li v-if="!checkout_enabled">
                    {{ t('billing::payments.admin.checkout_off') }}
                </li>
            </ul>
        </PageSection>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">
                {{ t('billing::payments.admin.counts') }}
            </h2>
            <div class="flex flex-wrap gap-2 text-sm">
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5"
                    :class="{ 'bg-muted': filters.status === '' }"
                    @click="filterBy('')"
                >
                    {{ t('billing::payments.admin.all') }}
                </button>
                <button
                    v-for="status in statuses"
                    :key="status"
                    type="button"
                    class="rounded-lg border px-3 py-1.5"
                    :class="{ 'bg-muted': filters.status === status }"
                    @click="filterBy(status)"
                >
                    {{ statusLabel(status) }}
                    ({{ counts[status] }})
                </button>
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">
                {{ t('billing::payments.admin.log') }}
            </h2>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{
                                    t('billing::payments.admin.column_received')
                                }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.column_type') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.column_status') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t('billing::payments.admin.column_attempts')
                                }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.column_code') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.column_action') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="event in events.data" :key="event.id">
                            <TableCell>
                                {{ formatDateTime(event.received_at) }}
                            </TableCell>
                            <TableCell>{{ event.type }}</TableCell>
                            <TableCell>
                                {{
                                    t(
                                        'billing::payments.admin.status.' +
                                            event.status,
                                    )
                                }}
                            </TableCell>
                            <TableCell>{{ event.attempts }}</TableCell>
                            <TableCell>
                                {{ event.error_code ?? '–' }}
                            </TableCell>
                            <TableCell>
                                <form
                                    v-if="reprocessable(event)"
                                    class="flex flex-wrap gap-2"
                                    @submit.prevent="submitReprocess(event)"
                                >
                                    <input
                                        v-model="reasons[event.id]"
                                        type="text"
                                        minlength="3"
                                        maxlength="500"
                                        required
                                        :placeholder="
                                            t('billing::payments.admin.reason')
                                        "
                                        class="h-9 min-w-48 rounded-lg border px-3 text-sm"
                                    />
                                    <button
                                        type="submit"
                                        class="h-9 rounded-lg bg-foreground px-3 text-sm font-medium text-background"
                                    >
                                        {{
                                            t(
                                                'billing::payments.admin.reprocess',
                                            )
                                        }}
                                    </button>
                                </form>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="events.data.length === 0">
                            <TableCell
                                colspan="6"
                                class="text-center text-muted-foreground"
                            >
                                {{ t('billing::payments.admin.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
            <div class="flex justify-end gap-2 text-sm">
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="events.prev_page_url === null"
                    @click="
                        router.get(
                            events.prev_page_url ?? paymentsIndex.url(),
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.previous') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="events.next_page_url === null"
                    @click="
                        router.get(
                            events.next_page_url ?? paymentsIndex.url(),
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.next') }}
                </button>
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">
                {{ t('billing::payments.admin.drift') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('billing::payments.admin.drift_note') }}
            </p>
            <p v-if="drift.length === 0" class="text-sm">
                {{ t('billing::payments.admin.drift_none') }}
            </p>
            <PageSection as="div" flush v-else class="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('billing::payments.admin.drift_tenant') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t('billing::payments.admin.drift_provider')
                                }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.drift_code') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::payments.admin.drift_checked') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in drift" :key="row.tenant_id">
                            <TableCell>#{{ row.tenant_id }}</TableCell>
                            <TableCell>{{ row.provider_status }}</TableCell>
                            <TableCell>{{ row.drift }}</TableCell>
                            <TableCell>
                                {{
                                    row.last_reconciled_at
                                        ? formatDateTime(row.last_reconciled_at)
                                        : '–'
                                }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </section>
    </PageContainer>
</template>
