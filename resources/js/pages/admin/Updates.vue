<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from '@/composables/useI18n';

type Release = {
    version: string;
    tag: string;
    published_at: string;
    prerelease: boolean;
    notes_url: string;
    min_upgrade_from: string;
    requires_maintenance: boolean;
    maintenance_reason: string;
    installable: boolean;
    reason: string | null;
    modules_changed: string[];
    migrations: { expand: number; contract: number };
    host_files?: { changed: string[]; requires_update: boolean } | null;
};

type HistoryEntry = {
    ts: string;
    deploy_id: string;
    command: string;
    status: string;
    from_version: string | null;
    to_version: string | null;
    message: string | null;
};

type Current = {
    installed: boolean;
    running: boolean;
    maintenance: boolean;
    active: { color: string; version: string } | null;
    inactive: { color: string; version: string } | null;
    last_result: HistoryEntry | null;
} | null;

type Pending = {
    id: string;
    action: string;
    version: string | null;
    requested_at: string;
    result: {
        status: string;
        outcome?: string | null;
        reason: string | null;
    } | null;
} | null;

const props = defineProps<{
    configured: boolean;
    version: string;
    agent: { online: boolean; heartbeat_at: string | null };
    current: Current;
    available: Release[];
    checked_at: string | null;
    check_error: string | null;
    notice: { message: string; version: string } | null;
    history: HistoryEntry[];
    pending: Pending;
    busy: boolean;
}>();

const { t, formatDateTime } = useI18n();

const page = usePage();
const form = useForm({ version: '', password: '' });
const updateError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.update ?? '';
});
const selected = ref<string | null>(null);
const rollingBack = ref(false);
const syncing = ref(false);

const canAct = computed(
    () => props.configured && props.agent.online && !props.busy,
);

const waiting = computed(() => props.busy);

const statusKeys: Record<string, string> = {
    success: 'admin.updates.status.success',
    failed: 'admin.updates.status.failed',
    rolled_back: 'admin.updates.status.rolled_back',
    rollback_failed: 'admin.updates.status.rollback_failed',
    refused: 'admin.updates.status.refused',
    executed: 'admin.updates.status.executed',
    rejected: 'admin.updates.status.rejected',
    expired: 'admin.updates.status.expired',
    busy: 'admin.updates.status.busy',
};

function statusLabel(status: string): string {
    const key = statusKeys[status];

    return key === undefined ? status : t(key);
}

function openInstall(version: string): void {
    form.reset();
    form.clearErrors();
    rollingBack.value = false;
    syncing.value = false;
    selected.value = version;
}

function openSync(version: string): void {
    form.reset();
    form.clearErrors();
    rollingBack.value = false;
    syncing.value = true;
    selected.value = version;
}

function openRollback(): void {
    form.reset();
    form.clearErrors();
    selected.value = null;
    syncing.value = false;
    rollingBack.value = true;
}

function close(): void {
    selected.value = null;
    rollingBack.value = false;
    syncing.value = false;
    form.reset();
}

function checkNow(): void {
    router.post('/admin/updates/check', {}, { preserveScroll: true });
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: close,
        onFinish: () => form.reset('password'),
    };

    if (rollingBack.value) {
        form.transform((data) => ({ password: data.password })).post(
            '/admin/updates/rollback',
            options,
        );

        return;
    }

    form.version = selected.value ?? '';
    form.transform((data) => data).post(
        syncing.value ? '/admin/updates/sync' : '/admin/updates/install',
        options,
    );
}

let timer: ReturnType<typeof setInterval> | null = null;

function startPolling(): void {
    if (timer !== null) {
        return;
    }

    timer = setInterval(() => {
        router.reload({ async: true });
    }, 4000);
}

function stopPolling(): void {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

onMounted(() => {
    if (waiting.value) {
        startPolling();
    }
});

watch(waiting, (value) => {
    if (value) {
        startPolling();
    } else {
        stopPolling();
    }
});

onBeforeUnmount(stopPolling);
</script>

<template>
    <Head :title="t('admin.updates.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('admin.updates.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.updates.description') }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <p
            v-if="!configured"
            class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
        >
            {{ t('admin.updates.not_configured') }}
        </p>

        <p
            v-if="updateError"
            class="rounded-xl border border-red-500/40 bg-red-500/10 p-3 text-sm text-red-700"
            role="alert"
        >
            {{ updateError }}
        </p>

        <p v-if="pending" class="rounded-xl border p-3 text-sm" role="status">
            <template v-if="pending.result === null">
                {{
                    t('admin.updates.pending', {
                        id: pending.id,
                        action: pending.action,
                    })
                }}
            </template>
            <template v-else>
                {{
                    t('admin.updates.pending_done', {
                        id: pending.id,
                        status: statusLabel(
                            pending.result.outcome ?? pending.result.status,
                        ),
                    })
                }}
                <span
                    v-if="pending.result.reason"
                    class="text-muted-foreground"
                >
                    {{ pending.result.reason }}
                </span>
            </template>
        </p>

        <p
            v-if="notice"
            class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
            role="status"
        >
            {{ notice.message }}
        </p>

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.updates.installed') }}
                </h2>
                <p class="mt-2 font-mono text-2xl">
                    {{ current?.active?.version ?? '-' }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ t('admin.updates.running_version') }}: {{ version }}
                </p>
                <p
                    v-if="current?.inactive"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ t('admin.updates.inactive') }}:
                    <span class="font-mono">
                        {{ current.inactive.version }}
                    </span>
                </p>
                <p
                    v-if="current?.maintenance"
                    class="mt-3 text-sm text-amber-700"
                >
                    {{ t('admin.updates.maintenance_on') }}
                </p>
                <p v-if="busy" class="mt-3 text-sm">
                    {{ t('admin.updates.busy') }}
                </p>
                <div v-if="current?.inactive" class="mt-4">
                    <button
                        type="button"
                        class="h-9 rounded-lg border px-3 text-sm hover:bg-muted disabled:opacity-50"
                        :disabled="!canAct"
                        @click="openRollback"
                    >
                        {{ t('admin.updates.rollback') }}
                    </button>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ t('admin.updates.rollback_hint') }}
                    </p>
                </div>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.updates.agent') }}
                </h2>
                <p
                    class="mt-2 text-lg"
                    :class="agent.online ? 'text-emerald-600' : 'text-red-600'"
                >
                    {{
                        agent.online
                            ? t('admin.updates.agent_online')
                            : t('admin.updates.agent_offline')
                    }}
                </p>
                <p
                    v-if="agent.heartbeat_at"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{
                        t('admin.updates.agent_last_seen', {
                            at: formatDateTime(agent.heartbeat_at),
                        })
                    }}
                </p>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.updates.available') }}
                </h2>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{
                        checked_at
                            ? t('admin.updates.checked_at', {
                                  at: formatDateTime(checked_at),
                              })
                            : t('admin.updates.never_checked')
                    }}
                </p>
                <p v-if="check_error" class="mt-1 text-xs text-red-600">
                    {{ t('admin.updates.check_error', { error: check_error }) }}
                </p>
                <button
                    type="button"
                    class="mt-3 h-9 rounded-lg border px-3 text-sm hover:bg-muted disabled:opacity-50"
                    :disabled="!canAct"
                    @click="checkNow"
                >
                    {{ t('admin.updates.check_now') }}
                </button>
            </section>
        </div>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.updates.available') }}
            </h2>
            <p
                v-if="available.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.updates.none') }}
            </p>
            <ul v-else class="mt-3 divide-y">
                <li
                    v-for="release in available"
                    :key="release.version"
                    class="flex flex-wrap items-start justify-between gap-3 py-3"
                >
                    <div class="flex flex-col gap-1 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-base">
                                {{ release.version }}
                            </span>
                            <span
                                v-if="release.prerelease"
                                class="rounded-full border px-2 py-0.5 text-xs"
                            >
                                {{ t('admin.updates.prerelease') }}
                            </span>
                            <span
                                v-if="release.requires_maintenance"
                                class="rounded-full border border-amber-500/50 px-2 py-0.5 text-xs"
                            >
                                {{ t('admin.updates.requires_maintenance') }}
                            </span>
                        </div>
                        <p
                            v-if="release.published_at"
                            class="text-xs text-muted-foreground"
                        >
                            {{ formatDateTime(release.published_at) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                t('admin.updates.migrations', {
                                    expand: release.migrations.expand,
                                    contract: release.migrations.contract,
                                })
                            }}
                        </p>
                        <p
                            v-if="release.modules_changed.length"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('admin.updates.modules_changed') }}:
                            {{ release.modules_changed.join(', ') }}
                        </p>
                        <p
                            v-if="release.host_files?.changed?.length"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('admin.updates.host_files_changed', {
                                    files: release.host_files.changed.join(
                                        ', ',
                                    ),
                                })
                            }}
                            <span
                                v-if="release.host_files.requires_update"
                                class="text-amber-700"
                            >
                                {{ t('admin.updates.host_files_required') }}
                            </span>
                        </p>
                        <p
                            v-if="release.maintenance_reason"
                            class="text-xs text-muted-foreground"
                        >
                            {{ release.maintenance_reason }}
                        </p>
                        <p
                            v-if="!release.installable && release.reason"
                            class="text-xs text-red-600"
                        >
                            {{ release.reason }}
                        </p>
                        <a
                            v-if="release.notes_url"
                            :href="release.notes_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-xs underline underline-offset-4"
                        >
                            {{ t('admin.updates.notes') }}
                        </a>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-if="release.host_files?.changed?.length"
                            type="button"
                            class="h-9 rounded-lg border px-3 text-sm hover:bg-muted disabled:opacity-50"
                            :disabled="!canAct"
                            @click="openSync(release.version)"
                        >
                            {{ t('admin.updates.sync_host_files') }}
                        </button>
                        <button
                            type="button"
                            class="h-9 rounded-lg border px-3 text-sm hover:bg-muted disabled:opacity-50"
                            :disabled="!canAct || !release.installable"
                            @click="openInstall(release.version)"
                        >
                            {{ t('admin.updates.install') }}
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <section
            v-if="selected !== null || rollingBack"
            class="rounded-xl border p-4"
            role="dialog"
            :aria-label="t('admin.updates.confirm_title')"
        >
            <h2 class="text-sm font-semibold">
                {{
                    rollingBack
                        ? t('admin.updates.confirm_rollback')
                        : t(
                              syncing
                                  ? 'admin.updates.confirm_sync'
                                  : 'admin.updates.confirm_install',
                              { version: selected ?? '' },
                          )
                }}
            </h2>
            <form class="mt-3 grid max-w-sm gap-3" @submit.prevent="submit">
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.updates.confirm_password') }}
                    </span>
                    <input
                        v-model="form.password"
                        type="password"
                        autocomplete="current-password"
                        class="h-10 rounded-lg border px-3"
                        required
                    />
                </label>
                <p v-if="form.errors.password" class="text-sm text-red-600">
                    {{ form.errors.password }}
                </p>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="h-9 rounded-lg border px-3 text-sm font-medium hover:bg-muted disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{
                            rollingBack
                                ? t('admin.updates.rollback')
                                : syncing
                                  ? t('admin.updates.sync_host_files')
                                  : t('admin.updates.install')
                        }}
                    </button>
                    <button
                        type="button"
                        class="h-9 rounded-lg px-3 text-sm hover:bg-muted"
                        @click="close"
                    >
                        {{ t('admin.updates.cancel') }}
                    </button>
                </div>
            </form>
        </section>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.updates.history') }}
            </h2>
            <p
                v-if="history.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.updates.history_empty') }}
            </p>
            <div v-else class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 pr-4 font-medium">
                                {{ t('admin.updates.col_time') }}
                            </th>
                            <th class="py-1 pr-4 font-medium">
                                {{ t('admin.updates.col_command') }}
                            </th>
                            <th class="py-1 pr-4 font-medium">
                                {{ t('admin.updates.col_versions') }}
                            </th>
                            <th class="py-1 pr-4 font-medium">
                                {{ t('admin.updates.col_status') }}
                            </th>
                            <th class="py-1 font-medium">
                                {{ t('admin.updates.col_message') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="entry in history"
                            :key="entry.deploy_id"
                            class="border-t"
                        >
                            <td class="py-1.5 pr-4 whitespace-nowrap">
                                {{ formatDateTime(entry.ts) }}
                            </td>
                            <td class="py-1.5 pr-4 font-mono text-xs">
                                {{ entry.command }}
                            </td>
                            <td
                                class="py-1.5 pr-4 font-mono text-xs whitespace-nowrap"
                            >
                                {{ entry.from_version ?? '-' }} →
                                {{ entry.to_version ?? '-' }}
                            </td>
                            <td class="py-1.5 pr-4">
                                {{ statusLabel(entry.status) }}
                            </td>
                            <td class="py-1.5 text-xs text-muted-foreground">
                                {{ entry.message }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
