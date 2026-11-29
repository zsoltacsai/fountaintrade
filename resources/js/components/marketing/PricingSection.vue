<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { focusRing, sectionIds } from '@/components/marketing/marketing';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import type { MoneyValue } from '@/types';

type PriceList = { HUF: number; EUR: number };

const { t, locale, formatCurrency, formatNumber } = useI18n();

const currency = computed<keyof PriceList>(() =>
    locale.value === 'hu' ? 'HUF' : 'EUR',
);

const money = (prices: PriceList): MoneyValue =>
    currency.value === 'HUF'
        ? { amount: prices.HUF, currency: 'HUF', fractionDigits: 0 }
        : { amount: prices.EUR, currency: 'EUR', fractionDigits: 2 };

const plans = [
    {
        name: 'welcome.pricing.plans.start.name',
        description: 'welcome.pricing.plans.start.description',
        prices: { HUF: 3990, EUR: 1090 },
        limits: { locations: 1, registers: 1, users: 2, products: 2000 },
        highlighted: false,
    },
    {
        name: 'welcome.pricing.plans.business.name',
        description: 'welcome.pricing.plans.business.description',
        prices: { HUF: 7990, EUR: 1990 },
        limits: { locations: 3, registers: 3, users: 10, products: 20000 },
        highlighted: true,
    },
    {
        name: 'welcome.pricing.plans.premium.name',
        description: 'welcome.pricing.plans.premium.description',
        prices: { HUF: 14990, EUR: 3990 },
        limits: { locations: 10, registers: 15, users: 50, products: 100000 },
        highlighted: false,
    },
];

const limitLabels = [
    { key: 'locations', label: 'welcome.pricing.limits.locations' },
    { key: 'registers', label: 'welcome.pricing.limits.registers' },
    { key: 'users', label: 'welcome.pricing.limits.users' },
    { key: 'products', label: 'welcome.pricing.limits.products' },
] as const;

const addonPrice = computed(() =>
    formatCurrency(money({ HUF: 1000, EUR: 300 })),
);
</script>

<template>
    <section
        :id="sectionIds.pricing"
        aria-labelledby="pricing-title"
        class="scroll-mt-4 border-t border-border"
    >
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6 lg:py-24">
            <div class="max-w-2xl">
                <h2
                    id="pricing-title"
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.pricing.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty text-foreground/80">
                    {{ t('welcome.pricing.subtitle') }}
                </p>
            </div>

            <ul class="mt-12 grid gap-4 md:grid-cols-3 lg:gap-6">
                <li
                    v-for="plan in plans"
                    :key="plan.name"
                    :class="
                        cn(
                            'flex flex-col rounded-lg border bg-card p-6 text-card-foreground lg:p-8',
                            plan.highlighted
                                ? 'border-foreground'
                                : 'border-border',
                        )
                    "
                >
                    <h3 class="text-xl font-semibold">{{ t(plan.name) }}</h3>
                    <p class="mt-1 text-foreground/80">
                        {{ t(plan.description) }}
                    </p>
                    <p class="mt-6 flex flex-wrap items-baseline gap-x-2">
                        <span
                            class="text-4xl font-semibold tracking-tight tabular-nums"
                        >
                            {{ formatCurrency(money(plan.prices)) }}
                        </span>
                        <span class="text-foreground/70">
                            {{ t('welcome.pricing.per_month') }}
                        </span>
                    </p>
                    <ul class="mt-6 space-y-2 text-sm">
                        <li
                            v-for="limit in limitLabels"
                            :key="limit.key"
                            class="flex items-start gap-2"
                        >
                            <Check
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                {{
                                    t(limit.label, {
                                        count: formatNumber(
                                            plan.limits[limit.key],
                                        ),
                                    })
                                }}
                            </span>
                        </li>
                    </ul>
                    <Button
                        as-child
                        :variant="plan.highlighted ? 'default' : 'outline'"
                        :class="cn('mt-8', focusRing)"
                    >
                        <Link :href="register()">
                            {{ t('welcome.cta.trial') }}
                        </Link>
                    </Button>
                </li>
            </ul>

            <div
                class="mt-6 flex flex-col gap-2 rounded-lg border border-border p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8"
            >
                <div>
                    <h3 class="font-semibold">
                        {{ t('welcome.pricing.addons.title') }}
                    </h3>
                    <p class="mt-1 text-foreground/80">
                        {{ t('welcome.pricing.addons.description') }}
                    </p>
                </div>
                <p class="shrink-0 font-semibold tabular-nums">
                    +{{ addonPrice }} {{ t('welcome.pricing.per_month') }}
                </p>
            </div>

            <p class="mt-6 text-sm text-foreground/70">
                {{ t('welcome.pricing.note') }}
            </p>
        </div>
    </section>
</template>
