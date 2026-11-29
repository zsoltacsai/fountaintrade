<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import {
    button,
    card,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import type { MoneyValue } from '@/types';

type PriceList = { HUF: number; EUR: number };

const { t, locale, formatCurrency, formatNumber } = useI18n();

const currency = computed<keyof PriceList>(() =>
    locale.value === 'hu' ? 'HUF' : 'EUR',
);

const paidMonthsPerYear = 11;

const isYearly = ref(false);

const periodLabel = computed(() =>
    t(
        isYearly.value
            ? 'welcome.pricing.per_year'
            : 'welcome.pricing.per_month',
    ),
);

const money = (prices: PriceList, months = 1): MoneyValue =>
    currency.value === 'HUF'
        ? { amount: prices.HUF * months, currency: 'HUF', fractionDigits: 0 }
        : { amount: prices.EUR * months, currency: 'EUR', fractionDigits: 2 };

const price = (prices: PriceList): string =>
    formatCurrency(money(prices, isYearly.value ? paidMonthsPerYear : 1));

const yearlySaving = (prices: PriceList): string =>
    formatCurrency(money(prices, 12 - paidMonthsPerYear));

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

const addonPrice = computed(() => price({ HUF: 1000, EUR: 300 }));
</script>

<template>
    <section
        :id="sectionIds.pricing"
        aria-labelledby="pricing-title"
        class="scroll-mt-4 border-t border-brand-line px-4 py-20 sm:px-6 lg:py-28"
    >
        <div class="mx-auto w-full max-w-6xl">
            <SectionHeading
                id="pricing-title"
                eyebrow="welcome.nav.pricing"
                title="welcome.pricing.title"
                subtitle="welcome.pricing.subtitle"
            />

            <div class="mt-10 flex flex-wrap items-center gap-3">
                <span
                    :class="
                        cn(
                            'text-sm font-medium',
                            isYearly
                                ? 'text-brand-ink-muted'
                                : 'text-brand-ink',
                        )
                    "
                    aria-hidden="true"
                >
                    {{ t('welcome.pricing.billing.monthly') }}
                </span>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="isYearly"
                    :aria-label="t('welcome.pricing.billing.label')"
                    :class="
                        cn(
                            'relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors',
                            focusRing,
                            isYearly ? 'bg-brand-accent' : 'bg-brand-tint',
                        )
                    "
                    @click="isYearly = !isYearly"
                >
                    <span
                        :class="
                            cn(
                                'inline-block size-5 rounded-full bg-brand-card shadow-sm transition-transform motion-reduce:transition-none',
                                isYearly ? 'translate-x-6' : 'translate-x-1',
                            )
                        "
                    />
                </button>
                <span
                    :class="
                        cn(
                            'text-sm font-medium',
                            isYearly
                                ? 'text-brand-ink'
                                : 'text-brand-ink-muted',
                        )
                    "
                    aria-hidden="true"
                >
                    {{ t('welcome.pricing.billing.yearly') }}
                </span>
                <span
                    class="rounded-full bg-brand-positive px-2.5 py-0.5 text-xs font-semibold text-brand"
                >
                    {{ t('welcome.pricing.billing.yearly_badge') }}
                </span>
            </div>

            <ul class="mt-6 grid gap-4 md:grid-cols-3">
                <li
                    v-for="plan in plans"
                    :key="plan.name"
                    :class="
                        cn(
                            'flex flex-col p-6 lg:p-8',
                            plan.highlighted
                                ? 'rounded-2xl bg-brand text-brand-foreground dark:border dark:border-brand-accent'
                                : card,
                        )
                    "
                >
                    <h3 class="text-xl font-semibold">{{ t(plan.name) }}</h3>
                    <p
                        :class="
                            plan.highlighted
                                ? 'mt-1 text-brand-foreground-muted'
                                : 'mt-1 text-brand-ink-muted'
                        "
                    >
                        {{ t(plan.description) }}
                    </p>
                    <p class="mt-6 flex flex-wrap items-baseline gap-x-2">
                        <span
                            class="text-3xl font-bold tracking-tight tabular-nums lg:text-4xl"
                        >
                            {{ price(plan.prices) }}
                        </span>
                        <span
                            :class="
                                plan.highlighted
                                    ? 'text-brand-foreground-muted'
                                    : 'text-brand-ink-muted'
                            "
                        >
                            {{ periodLabel }}
                        </span>
                    </p>
                    <p
                        v-if="isYearly"
                        class="mt-2 inline-flex self-start rounded-full bg-brand-positive/20 px-2.5 py-0.5 text-xs font-medium"
                    >
                        {{
                            t('welcome.pricing.yearly_saving', {
                                amount: yearlySaving(plan.prices),
                            })
                        }}
                    </p>
                    <ul class="mt-6 space-y-3 text-sm">
                        <li
                            v-for="limit in limitLabels"
                            :key="limit.key"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-positive text-brand"
                            >
                                <Check class="size-3" aria-hidden="true" />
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
                                    ? button.primaryOnBrand
                                    : button.outline,
                            )
                        "
                    >
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </li>
            </ul>

            <div
                class="mt-4 flex flex-col gap-4 rounded-2xl bg-brand-tint p-6 sm:flex-row sm:items-center sm:justify-between lg:p-8"
            >
                <div class="flex items-start gap-4">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-accent text-brand-accent-foreground"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="font-semibold">
                            {{ t('welcome.pricing.addons.title') }}
                        </h3>
                        <p class="mt-1">
                            {{ t('welcome.pricing.addons.description') }}
                        </p>
                    </div>
                </div>
                <p
                    class="shrink-0 rounded-full bg-brand-card px-4 py-2 font-semibold tabular-nums"
                >
                    +{{ addonPrice }} {{ periodLabel }}
                </p>
            </div>

            <p class="mt-6 text-sm text-brand-ink-muted">
                {{ t('welcome.pricing.note') }}
            </p>
        </div>
    </section>
</template>
