<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';

type Runtime = {
    php: string;
    laravel: string;
    environment: string;
    debug: boolean;
    timezone: string;
    queue: string;
    cache: string;
    database: string;
    filesystem: string;
};

type QueueDepth = {
    pending: number | null;
    delayed: number | null;
    reserved: number | null;
};

type Metrics = {
    version: string;
    queues: Record<string, QueueDepth>;
    failed_jobs: number | null;
    scheduler_heartbeat_age_seconds: number | null;
    exceptions: { window_minutes: number; count: number | null };
};

type HostCheck = { status: string; message: string };

type Host = {
    available: boolean;
    overall: string | null;
    updated_at: string | null;
    stale: boolean;
    checks: Record<string, HostCheck>;
};

const props = defineProps<{
    checks: Record<string, boolean>;
    runtime: Runtime;
    counts: Record<string, number>;
    metrics: Metrics;
    host: Host;
}>();

const { t, formatDateTime } = useI18n();

const backupChecks = computed(() =>
    Object.entries(props.host.checks).filter(([name]) =>
        ['backup', 'binlog', 'drill'].includes(name),
    ),
);

function statusLabel(status: string | null): string {
    return status === null ? '-' : t(`admin.system.status.${status}`);
}

function statusClass(status: string | null): string {
    if (status === 'ok') {
        return 'text-emerald-600';
    }

    if (status === 'warn' || status === 'unknown') {
        return 'text-amber-600';
    }

    return status === 'crit' ? 'text-red-600' : 'text-muted-foreground';
}

function depth(value: number | null): string {
    return value === null ? '-' : String(value);
}
</script>

<template>
    <Head :title="t('admin.system.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('admin.system.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.system.description') }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.system.checks') }}
                </h2>
                <ul class="mt-2 space-y-1 text-sm">
                    <li
                        v-for="(passed, name) in checks"
                        :key="name"
                        class="flex items-center justify-between"
                    >
                        <span class="font-mono text-xs">{{ name }}</span>
                        <span
                            :class="
                                passed ? 'text-emerald-600' : 'text-red-600'
                            "
                        >
                            {{ passed ? 'ok' : 'fail' }}
                        </span>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.system.runtime') }}
                </h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    <div
                        v-for="(value, key) in runtime"
                        :key="key"
                        class="flex justify-between gap-4"
                    >
                        <dt class="font-mono text-xs text-muted-foreground">
                            {{ key }}
                        </dt>
                        <dd class="font-mono text-xs">{{ value }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.system.queues') }}
                </h2>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>&nbsp;</TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.system.queue.pending') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.system.queue.delayed') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('admin.system.queue.reserved') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(queue, name) in metrics.queues"
                            :key="name"
                        >
                            <TableCell class="font-mono text-xs">{{
                                name
                            }}</TableCell>
                            <TableCell class="text-right">
                                {{ depth(queue.pending) }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ depth(queue.delayed) }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ depth(queue.reserved) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <dl class="mt-3 grid gap-1 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.system.failed_jobs') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ depth(metrics.failed_jobs) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.system.scheduler') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                metrics.scheduler_heartbeat_age_seconds === null
                                    ? t('admin.system.scheduler_missing')
                                    : t('admin.system.scheduler_age', {
                                          seconds:
                                              metrics.scheduler_heartbeat_age_seconds,
                                      })
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{
                                t('admin.system.exceptions', {
                                    minutes: metrics.exceptions.window_minutes,
                                })
                            }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ depth(metrics.exceptions.count) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.system.version') }}
                        </dt>
                        <dd class="font-mono text-xs">{{ metrics.version }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-xl border p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-sm font-semibold">
                        {{ t('admin.system.host') }}
                    </h2>
                    <span
                        v-if="host.available"
                        :class="statusClass(host.overall)"
                        class="text-xs font-medium"
                    >
                        {{ statusLabel(host.overall) }}
                    </span>
                </div>
                <p
                    v-if="!host.available"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    {{ t('admin.system.host_unavailable') }}
                </p>
                <template v-else>
                    <p v-if="host.stale" class="mt-2 text-sm text-amber-600">
                        {{ t('admin.system.host_stale') }}
                    </p>
                    <p
                        v-if="host.updated_at !== null"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ formatDateTime(host.updated_at) }}
                    </p>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li
                            v-for="(check, name) in host.checks"
                            :key="name"
                            class="flex items-start justify-between gap-4"
                        >
                            <span class="font-mono text-xs">{{ name }}</span>
                            <span class="text-right text-xs">
                                <span :class="statusClass(check.status)">
                                    {{ statusLabel(check.status) }}
                                </span>
                                <span class="block text-muted-foreground">
                                    {{ check.message }}
                                </span>
                            </span>
                        </li>
                    </ul>
                </template>
            </section>

            <section class="rounded-xl border p-4 lg:col-span-2">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.system.backups') }}
                </h2>
                <p
                    v-if="backupChecks.length === 0"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    {{ t('admin.system.backups_missing') }}
                </p>
                <ul v-else class="mt-2 space-y-1 text-sm">
                    <li
                        v-for="[name, check] in backupChecks"
                        :key="name"
                        class="flex items-start justify-between gap-4"
                    >
                        <span class="font-mono text-xs">{{ name }}</span>
                        <span class="text-right text-xs">
                            <span :class="statusClass(check.status)">
                                {{ statusLabel(check.status) }}
                            </span>
                            <span class="block text-muted-foreground">
                                {{ check.message }}
                            </span>
                        </span>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border p-4 lg:col-span-2">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.system.counts') }}
                </h2>
                <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-3">
                    <div
                        v-for="(value, key) in counts"
                        :key="key"
                        class="rounded-lg border p-3"
                    >
                        <dt class="text-xs text-muted-foreground">{{ key }}</dt>
                        <dd class="text-xl font-semibold">{{ value }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</template>
