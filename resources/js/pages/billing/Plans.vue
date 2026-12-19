<script setup lang="ts">
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import type { MoneyValue } from '@/types';
import { overview, quote as quoteRoute } from '@/routes/billing';
import { store as changeStore } from '@/routes/billing/change';
import { store as checkoutStore } from '@/routes/billing/checkout';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Cycle = 'monthly' | 'yearly';

type CatalogItem = {
    slug: string;
    name_hu: string;
    name_en: string;
    description_hu: string;
    description_en: string;
    monthly: MoneyValue;
    yearly: MoneyValue;
};

type CatalogAddon = CatalogItem & {
    eligible_plans: string[] | null;
};

type QuoteLine = {
    type: string;
    slug: string;
    included: boolean;
    amount: MoneyValue;
};

type Quote = {
    lines: QuoteLine[];
    total: MoneyValue;
};

const props = defineProps<{
    available: boolean;
    can_checkout: boolean;
    can_change: boolean;
    currency: string | null;
    plans: CatalogItem[];
    addons?: CatalogAddon[];
}>();

const { t, locale, formatCurrency } = useI18n();

const cycle = ref<Cycle>('monthly');
const plan = ref<string>(props.plans[0]?.slug ?? '');
const quote = ref<Quote | null>(null);
const failed = ref(false);
const selectedAddons = ref<string[]>([]);

const availableAddons = computed(() =>
    props.can_change
        ? []
        : (props.addons ?? []).filter(
              (addon) =>
                  addon.eligible_plans === null ||
                  addon.eligible_plans.includes(plan.value),
          ),
);

const http = useHttp<{ plan: string; addons: string[]; cycle: Cycle }, Quote>({
    plan: plan.value,
    addons: [],
    cycle: 'monthly',
});

const checkoutForm = useForm<{
    plan: string;
    addons: string[];
    cycle: Cycle;
}>({ plan: '', addons: [], cycle: 'monthly' });

const checkoutError = computed(
    () => (checkoutForm.errors as Record<string, string | undefined>).checkout,
);

const changeForm = useForm<{
    plan: string;
    addons: string[];
    cycle: Cycle;
}>({ plan: '', addons: [], cycle: 'monthly' });

const changeError = computed(
    () => (changeForm.errors as Record<string, string | undefined>).change,
);

function changePlan(): void {
    changeForm
        .transform(() => ({
            plan: plan.value,
            addons: [],
            cycle: cycle.value,
        }))
        .post(changeStore.url());
}

function subscribe(): void {
    checkoutForm
        .transform(() => ({
            plan: plan.value,
            addons: selectedAddons.value,
            cycle: cycle.value,
        }))
        .post(checkoutStore.url());
}

const requestId = ref(0);

function name(item: CatalogItem | CatalogAddon): string {
    return locale.value === 'hu' ? item.name_hu : item.name_en;
}

function description(item: CatalogItem | CatalogAddon): string {
    return locale.value === 'hu' ? item.description_hu : item.description_en;
}

function price(item: CatalogItem | CatalogAddon): string {
    return formatCurrency(
        cycle.value === 'monthly' ? item.monthly : item.yearly,
    );
}

const suffix = computed(() =>
    cycle.value === 'monthly'
        ? t('billing::prices.plans.per_month')
        : t('billing::prices.plans.per_year'),
);

async function refresh(): Promise<void> {
    if (!props.available || plan.value === '') {
        return;
    }

    const current = ++requestId.value;
    http.plan = plan.value;
    http.addons = selectedAddons.value;
    http.cycle = cycle.value;

    try {
        const result = await http.post(quoteRoute.url());

        if (current === requestId.value) {
            quote.value = result;
            failed.value = false;
        }
    } catch {
        if (current === requestId.value) {
            quote.value = null;
            failed.value = true;
        }
    }
}

watch(plan, () => {
    selectedAddons.value = selectedAddons.value.filter((slug) =>
        availableAddons.value.some((addon) => addon.slug === slug),
    );
});

watch([plan, cycle, selectedAddons], refresh, { immediate: true });
</script>

<template>
    <Head :title="t('billing::prices.plans.title')" />

    <PageContainer width="4xl">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <Heading
                :title="t('billing::prices.plans.title')"
                :description="t('billing::prices.plans.description')"
            />
            <Link
                :href="overview.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('billing::billing.overview.title') }}
            </Link>
        </div>

        <PageSection v-if="!available" class="text-sm" role="status">
            <p class="font-medium">
                {{ t('billing::prices.plans.unavailable_title') }}
            </p>
            <p class="mt-1 text-muted-foreground">
                {{ t('billing::prices.plans.unavailable_description') }}
            </p>
        </PageSection>

        <template v-else>
            <fieldset class="flex flex-wrap items-center gap-4 text-sm">
                <legend class="sr-only">
                    {{ t('billing::prices.plans.cycle') }}
                </legend>
                <label class="flex items-center gap-2">
                    <input v-model="cycle" type="radio" value="monthly" />
                    {{ t('billing::prices.plans.monthly') }}
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="cycle" type="radio" value="yearly" />
                    {{ t('billing::prices.plans.yearly') }}
                </label>
            </fieldset>

            <fieldset class="grid gap-3 sm:grid-cols-3">
                <legend class="sr-only">
                    {{ t('billing::prices.plans.pick') }}
                </legend>
                <label
                    v-for="item in plans"
                    :key="item.slug"
                    class="flex cursor-pointer flex-col gap-1 rounded-xl border p-4 text-sm has-[:checked]:border-foreground has-[:focus-visible]:ring-2"
                >
                    <input
                        v-model="plan"
                        type="radio"
                        name="plan"
                        :value="item.slug"
                        class="sr-only"
                    />
                    <span class="text-base font-semibold">{{
                        name(item)
                    }}</span>
                    <span class="text-muted-foreground">
                        {{ description(item) }}
                    </span>
                    <span class="mt-2 font-medium">
                        {{ price(item) }} {{ suffix }}
                    </span>
                    <span v-if="plan === item.slug" class="text-xs">
                        {{ t('billing::prices.plans.selected') }}
                    </span>
                </label>
            </fieldset>

            <fieldset
                v-if="availableAddons.length > 0"
                class="flex flex-col gap-2"
            >
                <legend class="text-sm font-medium">
                    {{ t('billing::prices.plans.addons') }}
                </legend>
                <label
                    v-for="addon in availableAddons"
                    :key="addon.slug"
                    class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm has-[:checked]:border-foreground has-[:focus-visible]:ring-2"
                >
                    <input
                        v-model="selectedAddons"
                        type="checkbox"
                        :value="addon.slug"
                        class="mt-1"
                    />
                    <span class="flex flex-col gap-0.5">
                        <span class="font-medium">{{ name(addon) }}</span>
                        <span class="text-muted-foreground">
                            {{ description(addon) }}
                        </span>
                        <span>{{ price(addon) }} {{ suffix }}</span>
                    </span>
                </label>
            </fieldset>

            <PageSection role="status" aria-live="polite">
                <p class="text-sm text-muted-foreground">
                    {{ t('billing::prices.plans.total') }}
                </p>
                <p v-if="quote" class="text-kpi">
                    {{ formatCurrency(quote.total) }} {{ suffix }}
                </p>
                <p v-else-if="failed" class="text-sm">
                    {{ t('billing::prices.plans.unavailable_quote') }}
                </p>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('billing::prices.plans.loading') }}
                </p>
            </PageSection>

            <div v-if="can_change" class="flex flex-col gap-2">
                <p class="text-sm text-muted-foreground">
                    {{ t('billing::changes.upgrade.notice') }}
                </p>
                <p
                    v-if="changeError"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ changeError }}
                </p>
                <div>
                    <button
                        type="button"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="changeForm.processing || quote === null"
                        @click="changePlan"
                    >
                        {{ t('billing::changes.upgrade.submit') }}
                    </button>
                </div>
            </div>
            <div v-else-if="can_checkout" class="flex flex-col gap-2">
                <p class="text-sm text-muted-foreground">
                    {{ t('billing::checkout.notice') }}
                </p>
                <p
                    v-if="checkoutError"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ checkoutError }}
                </p>
                <div>
                    <button
                        type="button"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="checkoutForm.processing || quote === null"
                        @click="subscribe"
                    >
                        {{
                            checkoutForm.processing
                                ? t('billing::checkout.starting')
                                : t('billing::checkout.subscribe')
                        }}
                    </button>
                </div>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                {{ t('billing::prices.plans.no_checkout') }}
            </p>
        </template>
    </PageContainer>
</template>
