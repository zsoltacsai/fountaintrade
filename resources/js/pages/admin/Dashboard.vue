<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Stats = {
    tenants: {
        total: number;
        active: number;
        trial: number;
        suspended: number;
    };
    users: number;
    plans: number;
    plans_used: Record<string, number>;
};

defineProps<{
    stats: Stats;
    checks: Record<string, boolean>;
}>();

const { t } = useI18n();
const { isActive } = useFeatures();
</script>

<template>
    <Head :title="t('admin.dashboard.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('admin.dashboard.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.dashboard.description') }}
                </p>
            </div>
            <div class="flex gap-2 text-sm">
                <Link
                    href="/admin/tenants"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.tenants') }}
                </Link>
                <Link
                    href="/admin/plans"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.plans') }}
                </Link>
                <Link
                    href="/admin/modules"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.modules') }}
                </Link>
                <Link
                    href="/admin/system"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.system') }}
                </Link>
                <Link
                    href="/admin/invoicing"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.invoicing') }}
                </Link>
                <Link
                    href="/admin/updates"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.updates') }}
                </Link>
                <Link
                    v-if="isActive('billing.subscriptions')"
                    :href="billingIndex.url()"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('billing::billing.admin.nav') }}
                </Link>
                <Link
                    href="/admin/integrations"
                    class="rounded-lg border px-3 py-1.5 hover:bg-muted"
                >
                    {{ t('admin.nav.integrations') }}
                </Link>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.stats.tenants') }}
                </p>
                <p class="mt-1 text-3xl font-semibold">
                    {{ stats.tenants.total }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ t('admin.stats.active') }}: {{ stats.tenants.active }} ·
                    {{ t('admin.stats.trial') }}: {{ stats.tenants.trial }} ·
                    {{ t('admin.stats.suspended') }}:
                    {{ stats.tenants.suspended }}
                </p>
            </PageSection>
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.stats.users') }}
                </p>
                <p class="mt-1 text-3xl font-semibold">{{ stats.users }}</p>
            </PageSection>
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.stats.plans') }}
                </p>
                <p class="mt-1 text-3xl font-semibold">{{ stats.plans }}</p>
            </PageSection>
            <PageSection as="div">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.stats.health') }}
                </p>
                <p class="mt-1 text-3xl font-semibold">
                    {{ Object.values(checks).every(Boolean) ? 'OK' : '!' }}
                </p>
            </PageSection>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <PageSection as="div">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.stats.plan_distribution') }}
                </h2>
                <ul class="mt-2 space-y-1 text-sm">
                    <li
                        v-for="(count, plan) in stats.plans_used"
                        :key="plan"
                        class="flex justify-between"
                    >
                        <span class="font-mono text-xs">{{ plan }}</span>
                        <span>{{ count }}</span>
                    </li>
                    <li
                        v-if="Object.keys(stats.plans_used).length === 0"
                        class="text-muted-foreground"
                    >
                        {{ t('admin.stats.no_subscriptions') }}
                    </li>
                </ul>
            </PageSection>

            <PageSection as="div">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.stats.checks') }}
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
            </PageSection>
        </div>
    </PageContainer>
</template>
