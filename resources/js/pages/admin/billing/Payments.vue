<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import {
    index as paymentsIndex,
    reprocess,
} from '@/routes/admin/billing/payments';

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

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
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

        <section
            class="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-3"
        >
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
        </section>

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
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">
                                {{
                                    t('billing::payments.admin.column_received')
                                }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.column_type') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.column_status') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{
                                    t('billing::payments.admin.column_attempts')
                                }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.column_code') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.column_action') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="event in events.data"
                            :key="event.id"
                            class="border-t"
                        >
                            <td class="px-4 py-2">
                                {{ formatDateTime(event.received_at) }}
                            </td>
                            <td class="px-4 py-2">{{ event.type }}</td>
                            <td class="px-4 py-2">
                                {{
                                    t(
                                        'billing::payments.admin.status.' +
                                            event.status,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-2">{{ event.attempts }}</td>
                            <td class="px-4 py-2">
                                {{ event.error_code ?? '–' }}
                            </td>
                            <td class="px-4 py-2">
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
                            </td>
                        </tr>
                        <tr v-if="events.data.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                {{ t('billing::payments.admin.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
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
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.drift_tenant') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{
                                    t('billing::payments.admin.drift_provider')
                                }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.drift_code') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::payments.admin.drift_checked') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in drift"
                            :key="row.tenant_id"
                            class="border-t"
                        >
                            <td class="px-4 py-2">#{{ row.tenant_id }}</td>
                            <td class="px-4 py-2">{{ row.provider_status }}</td>
                            <td class="px-4 py-2">{{ row.drift }}</td>
                            <td class="px-4 py-2">
                                {{
                                    row.last_reconciled_at
                                        ? formatDateTime(row.last_reconciled_at)
                                        : '–'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
