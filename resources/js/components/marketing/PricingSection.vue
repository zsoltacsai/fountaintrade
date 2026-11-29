<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, Plus } from '@lucide/vue';
import { computed } from 'vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { pill, sectionIds } from '@/components/marketing/marketing';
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
        class="scroll-mt-4 px-4 pt-20 sm:px-6 lg:pt-28"
    >
        <div class="mx-auto w-full max-w-6xl">
            <SectionHeading
                id="pricing-title"
                eyebrow="welcome.nav.pricing"
                title="welcome.pricing.title"
                subtitle="welcome.pricing.subtitle"
            />

            <ul class="mt-12 grid gap-4 md:grid-cols-3">
                <li
                    v-for="plan in plans"
                    :key="plan.name"
                    :class="
                        cn(
                            'flex flex-col rounded-3xl p-6 lg:p-8',
                            plan.highlighted
                                ? 'bg-brand text-brand-foreground'
                                : 'border border-border bg-brand-card',
                        )
                    "
                >
                    <h3 class="text-xl font-semibold">{{ t(plan.name) }}</h3>
                    <p
                        :class="
                            plan.highlighted
                                ? 'mt-1 text-brand-foreground/75'
                                : 'mt-1 text-foreground/75'
                        "
                    >
                        {{ t(plan.description) }}
                    </p>
                    <p class="mt-6 flex flex-wrap items-baseline gap-x-2">
                        <span
                            :class="
                                cn(
                                    'text-3xl font-semibold tracking-tight tabular-nums lg:text-4xl',
                                    plan.highlighted && 'text-brand-accent',
                                )
                            "
                        >
                            {{ formatCurrency(money(plan.prices)) }}
                        </span>
                        <span
                            :class="
                                plan.highlighted
                                    ? 'text-brand-foreground/70'
                                    : 'text-foreground/70'
                            "
                        >
                            {{ t('welcome.pricing.per_month') }}
                        </span>
                    </p>
                    <ul class="mt-6 space-y-3 text-sm">
                        <li
                            v-for="limit in limitLabels"
                            :key="limit.key"
                            class="flex items-center gap-3"
                        >
                            <span
                                :class="
                                    cn(
                                        'flex size-6 shrink-0 items-center justify-center rounded-full',
                                        plan.highlighted
                                            ? 'bg-brand-accent text-brand-accent-foreground'
                                            : 'bg-brand-tint text-brand dark:text-brand-accent',
                                    )
                                "
                            >
                                <Check class="size-3.5" aria-hidden="true" />
                            </span>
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
                    <Link
                        :href="register()"
                        :class="
                            cn(
                                'mt-8',
                                plan.highlighted
                                    ? pill.accentOnBrand
                                    : pill.outline,
                            )
                        "
                    >
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </li>
            </ul>

            <div
                class="mt-4 flex flex-col gap-4 rounded-3xl bg-brand-tint p-6 sm:flex-row sm:items-center sm:justify-between lg:p-8"
            >
                <div class="flex items-start gap-4">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-brand text-brand-accent"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="font-semibold">
                            {{ t('welcome.pricing.addons.title') }}
                        </h3>
                        <p class="mt-1 text-foreground/80">
                            {{ t('welcome.pricing.addons.description') }}
                        </p>
                    </div>
                </div>
                <p
                    class="shrink-0 rounded-full bg-brand-card px-4 py-2 font-semibold tabular-nums"
                >
                    +{{ addonPrice }} {{ t('welcome.pricing.per_month') }}
                </p>
            </div>

            <p class="mt-6 text-sm text-foreground/70">
                {{ t('welcome.pricing.note') }}
            </p>
        </div>
    </section>
</template>
