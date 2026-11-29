<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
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

defineProps<{
    checks: Record<string, boolean>;
    runtime: Runtime;
    counts: Record<string, number>;
}>();

const { t } = useI18n();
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
