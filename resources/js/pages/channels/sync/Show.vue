<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

type Group = {
    pending: number;
    failed: number;
    shadow: number;
    oldest_pending_age_seconds: number | null;
    last_success_at: string | null;
};

const props = defineProps<{
    overview: {
        connection: {
            id: number;
            name: string;
            status: string;
            mode: string;
            degraded_since: string | null;
            last_success_at: string | null;
            throttled_until: string | null;
        };
        groups: Record<string, Group>;
        unlinked_products: { count: number; capped: boolean };
        last_webhook_at: string | null;
        last_poll_at: string | null;
        links: Record<string, number>;
        orders: Record<string, number>;
        runs: {
            id: number;
            stream: string;
            trigger: string;
            status: string;
            started_at: string | null;
            finished_at: string | null;
            items_total: number;
            items_failed: number;
            error_code: string | null;
            summary: Record<string, number> | null;
        }[];
    };
    failures: {
        items: {
            id: number;
            kind: string;
            sku: string | null;
            external_id: string | null;
            error_code: string | null;
            attempts: number;
            last_attempt_at: string | null;
        }[];
        total: number;
        page: number;
        per_page: number;
    };
    can_manage: boolean;
    reconcile_halted: boolean;
}>();

const { t } = useI18n();

const base = computed(
    () => `/app/channels/connections/${props.overview.connection.id}`,
);
const reconcileRequested = ref(false);
const lastPage = computed(() =>
    Math.max(1, Math.ceil(props.failures.total / props.failures.per_page)),
);

const reload = () => router.reload();
const load = (page: number) =>
    router.get(`${base.value}/sync`, { page }, { preserveScroll: true });
const retry = (id: number) =>
    router.post(
        `${base.value}/sync/failures/${id}/retry`,
        {},
        { preserveScroll: true },
    );
const exclude = (id: number) =>
    router.post(
        `${base.value}/sync/failures/${id}/exclude`,
        {},
        { preserveScroll: true },
    );
const retryAll = () =>
    router.post(
        `${base.value}/sync/failures/retry`,
        {},
        { preserveScroll: true },
    );
const reconcile = (confirm: boolean) =>
    router.post(
        `${base.value}/sync/reconcile`,
        { confirm },
        {
            preserveScroll: true,
            onSuccess: () => {
                reconcileRequested.value = true;
            },
        },
    );

const age = (seconds: number | null): string =>
    seconds === null ? '-' : `${Math.round(seconds / 60)} min`;
const when = (value: string | null): string =>
    value === null
        ? t('channels::channels.sync.never')
        : new Date(value).toLocaleString();
const counts = (values: Record<string, number>): string =>
    Object.entries(values)
        .map(([key, count]) => `${key}: ${count}`)
        .join(', ') || '-';
</script>

<template>
    <Head :title="t('channels::channels.sync.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
        <Heading
            :title="t('channels::channels.sync.title')"
            :description="t('channels::channels.sync.description')"
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button as-child variant="outline">
                <Link :href="base">{{
                    t('channels::channels.sync.back')
                }}</Link>
            </Button>
            <Button variant="outline" data-test="sync-refresh" @click="reload"
                >↻</Button
            >
            <span class="text-sm" data-test="sync-status">
                {{ overview.connection.name }}:
                {{ overview.connection.status }} /
                {{ overview.connection.mode }}
            </span>
        </div>

        <section class="grid gap-3 sm:grid-cols-2">
            <div
                v-for="(group, name) in overview.groups"
                :key="name"
                class="rounded-md border p-3 text-sm"
                :data-test="`sync-group-${name}`"
            >
                <h2 class="font-medium">
                    {{ t(`channels::channels.sync.groups.${name}`) }}
                </h2>
                <p>
                    {{ t('channels::channels.sync.counts.pending') }}:
                    <span data-test="sync-pending">{{ group.pending }}</span>
                </p>
                <p>
                    {{ t('channels::channels.sync.counts.failed') }}:
                    <span data-test="sync-failed">{{ group.failed }}</span>
                </p>
                <p>
                    {{ t('channels::channels.sync.counts.shadow') }}:
                    {{ group.shadow }}
                </p>
                <p>
                    {{ t('channels::channels.sync.counts.oldest') }}:
                    {{ age(group.oldest_pending_age_seconds) }}
                </p>
                <p>
                    {{ t('channels::channels.sync.counts.last_success') }}:
                    {{ when(group.last_success_at) }}
                </p>
            </div>
        </section>

        <section class="flex flex-col gap-1 text-sm">
            <p data-test="sync-unlinked">
                {{ t('channels::channels.sync.unlinked') }}:
                {{ overview.unlinked_products.count }}
                <span v-if="overview.unlinked_products.capped">
                    ({{ t('channels::channels.sync.capped') }})
                </span>
            </p>
            <p>
                {{ t('channels::channels.sync.last_webhook') }}:
                {{ when(overview.last_webhook_at) }}
            </p>
            <p>
                {{ t('channels::channels.sync.last_poll') }}:
                {{ when(overview.last_poll_at) }}
            </p>
            <p data-test="sync-links">
                {{ t('channels::channels.sync.links') }}:
                {{ counts(overview.links) }}
            </p>
            <p data-test="sync-orders">
                {{ t('channels::channels.sync.orders') }}:
                {{ counts(overview.orders) }}
            </p>
        </section>

        <section v-if="can_manage" class="flex flex-col gap-2">
            <h2 class="text-lg font-medium">
                {{ t('channels::channels.sync.reconcile.title') }}
            </h2>
            <p v-if="reconcile_halted" class="text-sm" data-test="sync-halted">
                {{ t('channels::channels.sync.reconcile.halted') }}
            </p>
            <p
                v-if="reconcileRequested"
                class="text-sm"
                data-test="sync-reconcile-queued"
            >
                {{ t('channels::channels.sync.reconcile.queued') }}
            </p>
            <div class="flex flex-wrap gap-3">
                <Button
                    variant="outline"
                    data-test="sync-reconcile"
                    @click="reconcile(false)"
                >
                    {{ t('channels::channels.sync.reconcile.run') }}
                </Button>
                <Button
                    v-if="reconcile_halted"
                    data-test="sync-reconcile-confirm"
                    @click="reconcile(true)"
                >
                    {{ t('channels::channels.sync.reconcile.confirm') }}
                </Button>
            </div>
        </section>

        <section class="flex flex-col gap-2">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-medium">
                    {{ t('channels::channels.sync.failures.title') }} ({{
                        failures.total
                    }})
                </h2>
                <Button
                    v-if="can_manage && failures.total > 0"
                    variant="outline"
                    data-test="sync-retry-all"
                    @click="retryAll"
                >
                    {{ t('channels::channels.sync.failures.retry_all') }}
                </Button>
            </div>
            <p
                v-if="failures.items.length === 0"
                class="text-sm"
                data-test="sync-failures-empty"
            >
                {{ t('channels::channels.sync.failures.empty') }}
            </p>
            <table v-else class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.failures.columns.kind',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.failures.columns.product',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.failures.columns.error',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.failures.columns.attempts',
                                )
                            }}
                        </th>
                        <th class="py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in failures.items"
                        :key="item.id"
                        class="border-b"
                        data-test="sync-failure-row"
                    >
                        <td class="py-2">{{ item.kind }}</td>
                        <td class="py-2">{{ item.sku ?? item.external_id }}</td>
                        <td class="py-2">{{ item.error_code }}</td>
                        <td class="py-2">{{ item.attempts }}</td>
                        <td class="flex gap-2 py-2">
                            <Button
                                v-if="can_manage"
                                size="sm"
                                variant="outline"
                                data-test="sync-retry"
                                @click="retry(item.id)"
                            >
                                {{
                                    t('channels::channels.sync.failures.retry')
                                }}
                            </Button>
                            <Button
                                v-if="can_manage"
                                size="sm"
                                variant="outline"
                                data-test="sync-exclude"
                                @click="exclude(item.id)"
                            >
                                {{
                                    t(
                                        'channels::channels.sync.failures.exclude',
                                    )
                                }}
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="lastPage > 1" class="flex items-center gap-3 text-sm">
                <Button
                    variant="outline"
                    :disabled="failures.page <= 1"
                    @click="load(failures.page - 1)"
                    >‹</Button
                >
                {{ failures.page }} / {{ lastPage }}
                <Button
                    variant="outline"
                    :disabled="failures.page >= lastPage"
                    @click="load(failures.page + 1)"
                    >›</Button
                >
            </div>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-lg font-medium">
                {{ t('channels::channels.sync.runs.title') }}
            </h2>
            <p
                v-if="overview.runs.length === 0"
                class="text-sm"
                data-test="sync-runs-empty"
            >
                {{ t('channels::channels.sync.runs.empty') }}
            </p>
            <table v-else class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="py-2">
                            {{
                                t('channels::channels.sync.runs.columns.stream')
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.runs.columns.trigger',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t('channels::channels.sync.runs.columns.status')
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.sync.runs.columns.started',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t('channels::channels.sync.runs.columns.items')
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t('channels::channels.sync.runs.columns.error')
                            }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="run in overview.runs"
                        :key="run.id"
                        class="border-b"
                        data-test="sync-run-row"
                    >
                        <td class="py-2">{{ run.stream }}</td>
                        <td class="py-2">{{ run.trigger }}</td>
                        <td class="py-2">{{ run.status }}</td>
                        <td class="py-2">{{ when(run.started_at) }}</td>
                        <td class="py-2">
                            {{ run.items_total }} / {{ run.items_failed }}
                        </td>
                        <td class="py-2">{{ run.error_code ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
