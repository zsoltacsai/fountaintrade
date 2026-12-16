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
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type PlanRow = {
    slug: string;
    name: string;
    description: string;
    is_public: boolean;
    prices: Record<string, number>;
    limits: Record<string, number | null>;
    modules: string[];
    features: string[];
};

type AddonRow = {
    slug: string;
    name: string;
    limits: Record<string, number | null>;
};

defineProps<{
    plans: PlanRow[];
    addons: AddonRow[];
}>();

const { t } = useI18n();
</script>

<template>
    <Head :title="t('admin.plans.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('admin.plans.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.plans.description') }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('admin.plans.slug') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.plans.name') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.plans.prices') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.plans.limits') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.plans.public') }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="plan in plans"
                        :key="plan.slug"
                        class="align-top"
                    >
                        <TableCell class="font-mono text-xs">
                            {{ plan.slug }}
                        </TableCell>
                        <TableCell>
                            <p class="font-medium">{{ plan.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ plan.description }}
                            </p>
                        </TableCell>
                        <TableCell class="font-mono text-xs">
                            <span
                                v-for="(amount, currency) in plan.prices"
                                :key="currency"
                                class="block"
                            >
                                {{ currency }} {{ amount }}
                            </span>
                        </TableCell>
                        <TableCell class="font-mono text-xs">
                            <span
                                v-for="(limit, key) in plan.limits"
                                :key="key"
                                class="block"
                            >
                                {{ key }}: {{ limit ?? '∞' }}
                            </span>
                        </TableCell>
                        <TableCell>
                            {{ plan.is_public ? '✓' : '—' }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <section>
            <h2 class="text-sm font-semibold">{{ t('admin.plans.addons') }}</h2>
            <ul class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="addon in addons"
                    :key="addon.slug"
                    class="rounded-xl border p-3 text-sm"
                >
                    <p class="font-medium">{{ addon.name }}</p>
                    <p class="font-mono text-xs text-muted-foreground">
                        {{ addon.slug }}
                    </p>
                    <p class="mt-1 font-mono text-xs">
                        <span
                            v-for="(limit, key) in addon.limits"
                            :key="key"
                            class="block"
                        >
                            {{ key }}: {{ limit ?? '∞' }}
                        </span>
                    </p>
                </li>
            </ul>
        </section>
    </PageContainer>
</template>
