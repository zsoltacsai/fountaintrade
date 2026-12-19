<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, Mail } from '@lucide/vue';
import { computed, ref } from 'vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import {
    currencyForLocale,
    marketingPlans,
    planPrice,
    planYearlySaving,
} from '@/components/marketing/plans';
import type { PlanPrices } from '@/components/marketing/plans';
import {
    button,
    card,
    contactHref,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import { Badge } from '@/components/ui/badge';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { register } from '@/routes';

const { t, locale, formatCurrency, formatNumber } = useI18n();

const currency = computed(() => currencyForLocale(locale.value));

const isYearly = ref(false);

const periodLabel = computed(() =>
    t(
        isYearly.value
            ? 'welcome.pricing.per_year'
            : 'welcome.pricing.per_month',
    ),
);

const price = (monthly: PlanPrices): string =>
    formatCurrency(planPrice(monthly, currency.value, isYearly.value));

const yearlySaving = (monthly: PlanPrices): string =>
    formatCurrency(planYearlySaving(monthly, currency.value));

const limitLabels = [
    { key: 'users', label: 'welcome.pricing.limits.users' },
    { key: 'locations', label: 'welcome.pricing.limits.locations' },
] as const;
</script>

<template>
    <section
        :id="sectionIds.pricing"
        aria-labelledby="pricing-title"
        class="scroll-mt-4 border-t border-brand-line px-4 py-20 sm:px-6 lg:py-28"
    >
        <div class="mx-auto w-full max-w-6xl">
            <div
                class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between"
            >
                <SectionHeading
                    id="pricing-title"
                    eyebrow="welcome.nav.pricing"
                    title="welcome.pricing.title"
                    subtitle="welcome.pricing.subtitle"
                />
                <Badge
                    variant="warning"
                    class="self-start px-3 py-1 text-sm lg:self-auto"
                >
                    {{ t('welcome.pricing.preliminary') }}
                </Badge>
            </div>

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
                    v-for="plan in marketingPlans"
                    :key="plan.slug"
                    :class="
                        cn(
                            'flex flex-col p-6 lg:p-8',
                            plan.highlighted
                                ? 'rounded-2xl bg-brand text-brand-foreground dark:border dark:border-brand-accent'
                                : card,
                        )
                    "
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-xl font-semibold">
                            {{ t(plan.name) }}
                        </h3>
                        <span
                            v-if="plan.highlighted"
                            class="rounded-full bg-brand-positive px-2.5 py-0.5 text-xs font-semibold text-brand"
                        >
                            {{ t('welcome.pricing.recommended') }}
                        </span>
                    </div>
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
                            {{ price(plan.monthly) }}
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
                                amount: yearlySaving(plan.monthly),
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
                        <li class="flex items-center gap-3">
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-positive text-brand"
                            >
                                <Check class="size-3" aria-hidden="true" />
                            </span>
                            <span v-if="plan.limits.products !== null">
                                {{
                                    t('welcome.pricing.limits.products', {
                                        count: formatNumber(
                                            plan.limits.products,
                                        ),
                                    })
                                }}
                            </span>
                            <span v-else>
                                {{
                                    t(
                                        'welcome.pricing.limits.products_unlimited',
                                    )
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
                        {{ t('welcome.cta.account') }}
                    </Link>
                </li>
            </ul>

            <div
                class="mt-4 flex flex-col gap-4 rounded-2xl bg-brand-tint p-6 sm:flex-row sm:items-center sm:justify-between lg:p-8"
            >
                <div>
                    <h3 class="font-semibold text-brand-ink">
                        {{ t('welcome.pricing.enterprise.title') }}
                    </h3>
                    <p class="mt-1 text-brand-ink">
                        {{ t('welcome.pricing.enterprise.description') }}
                    </p>
                </div>
                <a :href="contactHref" :class="cn(button.outline, 'shrink-0')">
                    <Mail aria-hidden="true" />
                    {{ t('welcome.pricing.enterprise.cta') }}
                </a>
            </div>

            <p class="mt-6 max-w-3xl text-sm text-brand-ink-muted">
                {{ t('welcome.pricing.note') }}
            </p>
        </div>
    </section>
</template>
