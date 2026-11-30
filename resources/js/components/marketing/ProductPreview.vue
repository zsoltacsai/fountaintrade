<script setup lang="ts">
import {
    Coffee,
    Croissant,
    Milk,
    ReceiptText,
    TrendingUp,
    Wallet,
} from '@lucide/vue';
import { card } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import type { MoneyValue } from '@/types';

const { t, currency, formatCurrency, formatDate } = useI18n();

type Amounts = { HUF: number; EUR: number };

const money = (amounts: Amounts): MoneyValue =>
    currency.value === 'HUF'
        ? { amount: amounts.HUF, currency: 'HUF', fractionDigits: 0 }
        : { amount: amounts.EUR, currency: 'EUR', fractionDigits: 2 };

const revenueToday: Amounts = { HUF: 128400, EUR: 32000 };
const averageBasket: Amounts = { HUF: 3420, EUR: 850 };

const days = [
    { date: new Date(2026, 10, 23), share: 58 },
    { date: new Date(2026, 10, 24), share: 46 },
    { date: new Date(2026, 10, 25), share: 64 },
    { date: new Date(2026, 10, 26), share: 52 },
    {
        date: new Date(2026, 10, 27),
        share: 100,
        amount: { HUF: 152600, EUR: 38000 },
    },
    { date: new Date(2026, 10, 28), share: 74 },
    { date: new Date(2026, 10, 29), share: 40 },
];

const sales = [
    {
        icon: Croissant,
        label: 'welcome.preview.item_bread',
        amount: { HUF: 890, EUR: 220 },
        status: 'welcome.preview.status_done',
        isDone: true,
    },
    {
        icon: Milk,
        label: 'welcome.preview.item_milk',
        amount: { HUF: 858, EUR: 215 },
        status: 'welcome.preview.status_done',
        isDone: true,
    },
    {
        icon: Coffee,
        label: 'welcome.preview.item_coffee',
        amount: { HUF: 2490, EUR: 620 },
        status: 'welcome.preview.status_pending',
        isDone: false,
    },
];

const weekday = (date: Date): string =>
    formatDate(date, { dateStyle: undefined, weekday: 'short' });
</script>

<template>
    <figure
        role="img"
        :aria-label="t('welcome.preview.label')"
        class="relative mx-auto w-full max-w-md"
    >
        <div aria-hidden="true" class="space-y-3 text-brand-ink">
            <div class="grid grid-cols-2 gap-3">
                <div :class="cn(card, 'p-4')">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-semibold">
                            {{ t('welcome.preview.revenue_today') }}
                        </p>
                        <Wallet class="size-4 shrink-0 text-brand-accent" />
                    </div>
                    <p
                        class="mt-3 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                    >
                        {{ formatCurrency(money(revenueToday)) }}
                    </p>
                    <p
                        class="mt-2 inline-flex items-center gap-1 rounded-full bg-brand-positive/20 px-2 py-0.5 text-xs font-medium"
                    >
                        <TrendingUp class="size-3 shrink-0" />
                        {{ t('welcome.preview.change', { percent: '12' }) }}
                    </p>
                </div>
                <div :class="cn(card, 'p-4')">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-semibold">
                            {{ t('welcome.preview.average_basket') }}
                        </p>
                        <ReceiptText
                            class="size-4 shrink-0 text-brand-accent"
                        />
                    </div>
                    <p
                        class="mt-3 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                    >
                        {{ formatCurrency(money(averageBasket)) }}
                    </p>
                    <p class="mt-2 text-xs text-brand-ink-muted">
                        {{ t('welcome.preview.receipts', { count: '38' }) }}
                    </p>
                </div>
            </div>

            <div :class="cn(card, 'p-4')">
                <p class="text-sm font-semibold">
                    {{ t('welcome.preview.chart_title') }}
                </p>
                <div class="mt-4 flex h-32 items-end justify-between gap-2">
                    <div
                        v-for="day in days"
                        :key="day.date.toISOString()"
                        class="flex h-full flex-1 flex-col items-center justify-end gap-2"
                    >
                        <span
                            v-if="day.amount"
                            class="text-[10px] font-semibold tabular-nums"
                        >
                            {{ formatCurrency(money(day.amount)) }}
                        </span>
                        <span
                            :class="
                                cn(
                                    'w-full max-w-7 rounded-lg',
                                    day.amount
                                        ? 'bg-brand-accent'
                                        : 'bg-brand-tint',
                                )
                            "
                            :style="{ height: `${day.share * 0.7}%` }"
                        />
                        <span
                            :class="
                                cn(
                                    'text-[10px]',
                                    day.amount
                                        ? 'font-semibold text-brand-accent'
                                        : 'text-brand-ink-muted',
                                )
                            "
                        >
                            {{ weekday(day.date) }}
                        </span>
                    </div>
                </div>
            </div>

            <div :class="cn(card, 'p-4')">
                <p class="text-sm font-semibold">
                    {{ t('welcome.preview.recent') }}
                </p>
                <ul class="mt-3 divide-y divide-brand-line">
                    <li
                        v-for="sale in sales"
                        :key="sale.label"
                        class="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-surface"
                        >
                            <component :is="sale.icon" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">
                                {{ t(sale.label) }}
                            </span>
                            <span
                                class="block text-xs text-brand-ink-muted tabular-nums"
                            >
                                {{ formatCurrency(money(sale.amount)) }}
                            </span>
                        </span>
                        <span
                            :class="
                                cn(
                                    'rounded-full px-2.5 py-1 text-[11px] font-medium',
                                    sale.isDone
                                        ? 'bg-brand-positive/20'
                                        : 'bg-brand-tint',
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
