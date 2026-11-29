<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';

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

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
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

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.plans.slug') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.plans.name') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.plans.prices') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.plans.limits') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.plans.public') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="plan in plans"
                        :key="plan.slug"
                        class="border-t align-top"
                    >
                        <td class="px-4 py-2 font-mono text-xs">
                            {{ plan.slug }}
                        </td>
                        <td class="px-4 py-2">
                            <p class="font-medium">{{ plan.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ plan.description }}
                            </p>
                        </td>
                        <td class="px-4 py-2 font-mono text-xs">
                            <span
                                v-for="(amount, currency) in plan.prices"
                                :key="currency"
                                class="block"
                            >
                                {{ currency }} {{ amount }}
                            </span>
                        </td>
                        <td class="px-4 py-2 font-mono text-xs">
                            <span
                                v-for="(limit, key) in plan.limits"
                                :key="key"
                                class="block"
                            >
                                {{ key }}: {{ limit ?? '∞' }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            {{ plan.is_public ? '✓' : '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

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
    </div>
</template>
