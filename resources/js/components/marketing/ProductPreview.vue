<script setup lang="ts">
import { Coffee, Croissant, Milk, TrendingUp } from '@lucide/vue';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import type { MoneyValue } from '@/types';

const { t, formatCurrency, formatDate } = useI18n();

const huf = (amount: number): MoneyValue => ({
    amount,
    currency: 'HUF',
    fractionDigits: 0,
});

const days = [
    { date: new Date(2026, 10, 23), sales: 62, purchases: 48 },
    { date: new Date(2026, 10, 24), sales: 48, purchases: 70 },
    { date: new Date(2026, 10, 25), sales: 74, purchases: 56 },
    { date: new Date(2026, 10, 26), sales: 66, purchases: 44 },
    { date: new Date(2026, 10, 27), sales: 92, purchases: 64 },
    { date: new Date(2026, 10, 28), sales: 80, purchases: 58 },
];

const sales = [
    {
        icon: Croissant,
        label: 'welcome.preview.item_bread',
        amount: 890,
        status: 'welcome.preview.status_done',
        isDone: true,
    },
    {
        icon: Milk,
        label: 'welcome.preview.item_milk',
        amount: 858,
        status: 'welcome.preview.status_done',
        isDone: true,
    },
    {
        icon: Coffee,
        label: 'welcome.preview.item_coffee',
        amount: 2490,
        status: 'welcome.preview.status_pending',
        isDone: false,
    },
];
</script>

<template>
    <figure
        role="img"
        :aria-label="t('welcome.preview.label')"
        class="relative mx-auto w-full max-w-md"
    >
        <div
            aria-hidden="true"
            class="space-y-3 rounded-3xl bg-brand-surface p-3 text-brand-ink"
        >
            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-brand-card p-4">
                    <p class="text-xs text-brand-ink-muted">
                        {{ t('welcome.preview.revenue_today') }}
                    </p>
                    <p
                        class="mt-2 text-xl font-semibold tracking-tight tabular-nums sm:text-2xl"
                    >
                        {{ formatCurrency(huf(128400)) }}
                    </p>
                    <p
                        class="mt-2 flex items-start gap-1 text-xs font-medium text-brand-muted dark:text-brand-foreground-muted"
                    >
                        <TrendingUp class="mt-0.5 size-3.5 shrink-0" />
                        {{ t('welcome.preview.change', { percent: '12' }) }}
                    </p>
                </div>
                <div
                    class="rounded-2xl bg-brand p-4 text-brand-foreground dark:border dark:border-brand-line"
                >
                    <p class="text-xs text-brand-foreground-muted">
                        {{ t('welcome.preview.average_basket') }}
                    </p>
                    <p
                        class="mt-2 text-xl font-semibold tracking-tight tabular-nums sm:text-2xl"
                    >
                        {{ formatCurrency(huf(3420)) }}
                    </p>
                    <p
                        class="mt-2 inline-flex rounded-full bg-brand-accent px-2 py-0.5 text-xs font-medium text-brand-accent-foreground"
                    >
                        {{ t('welcome.preview.receipts', { count: '38' }) }}
                    </p>
                </div>
            </div>

            <div class="rounded-2xl bg-brand-card p-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-medium">
                        {{ t('welcome.preview.chart_title') }}
                    </p>
                    <div class="flex items-center gap-3 text-[11px]">
                        <span class="flex items-center gap-1.5">
                            <span
                                class="size-2.5 rounded-sm bg-brand-muted dark:bg-brand-foreground-muted"
                            />
                            {{ t('welcome.preview.sales') }}
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="size-2.5 rounded-sm bg-brand-accent" />
                            {{ t('welcome.preview.purchases') }}
                        </span>
                    </div>
                </div>
                <div class="mt-4 flex h-28 items-end justify-between gap-2">
                    <div
                        v-for="day in days"
                        :key="day.date.toISOString()"
                        class="flex flex-1 flex-col items-center gap-2"
                    >
                        <div
                            class="flex h-24 w-full items-end justify-center gap-1"
                        >
                            <span
                                class="w-2.5 rounded-t-full bg-brand-muted sm:w-3 dark:bg-brand-foreground-muted"
                                :style="{ height: `${day.sales}%` }"
                            />
                            <span
                                class="w-2.5 rounded-t-full bg-brand-accent sm:w-3"
                                :style="{ height: `${day.purchases}%` }"
                            />
                        </div>
                        <span class="text-[10px] text-brand-ink-muted">
                            {{
                                formatDate(day.date, {
                                    dateStyle: undefined,
                                    weekday: 'short',
                                })
                            }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-brand-card p-4">
                <p class="text-sm font-medium">
                    {{ t('welcome.preview.recent') }}
                </p>
                <ul class="mt-3 space-y-3">
                    <li
                        v-for="sale in sales"
                        :key="sale.label"
                        class="flex items-center gap-3"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-surface dark:bg-brand"
                        >
                            <component :is="sale.icon" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm">
                                {{ t(sale.label) }}
                            </span>
                            <span
                                class="block text-xs text-brand-ink-muted tabular-nums"
                            >
                                {{ formatCurrency(huf(sale.amount)) }}
                            </span>
                        </span>
                        <span
                            :class="
                                cn(
                                    'rounded-full px-2.5 py-1 text-[11px] font-medium',
                                    sale.isDone
                                        ? 'bg-brand-accent text-brand-accent-foreground'
                                        : 'bg-brand-warning text-brand-accent-foreground',
                                )
                            "
                        >
                            {{ t(sale.status) }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </figure>
</template>
