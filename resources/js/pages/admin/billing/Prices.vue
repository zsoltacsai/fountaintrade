<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import { store as pricesStore } from '@/routes/admin/billing/prices';

type Cycle = 'monthly' | 'yearly';

type PriceItem = {
    key: string;
    type: 'plan' | 'addon';
    slug: string;
    name_hu: string;
    name_en: string;
};

type VersionRow = {
    version: number;
    status: 'draft' | 'active' | 'retired';
    rows: number;
    valid_from: string | null;
    created_at: string | null;
};

type Matrix = Record<string, Record<string, Record<Cycle, string>>>;

const props = defineProps<{
    versions: VersionRow[];
    active_version: number | null;
    items: PriceItem[];
    currencies: string[];
    active_prices: Matrix;
}>();

const { t, locale, formatDate } = useI18n();

const form = useForm<{ reason: string; prices: Matrix }>({
    reason: '',
    prices: JSON.parse(JSON.stringify(props.active_prices)) as Matrix,
});

function itemName(item: PriceItem): string {
    return locale.value === 'hu' ? item.name_hu : item.name_en;
}

function submit(): void {
    form.post(pricesStore.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('reason'),
    });
}

function fieldError(
    item: PriceItem,
    currency: string,
    cycle: Cycle,
): string | undefined {
    return (form.errors as Record<string, string>)[
        `prices.${item.key}.${currency}.${cycle}`
    ];
}
</script>

<template>
    <Head :title="t('billing::prices.admin.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('billing::prices.admin.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('billing::prices.admin.description') }}
                </p>
            </div>
            <Link
                :href="billingIndex.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('billing::prices.admin.back') }}
            </Link>
        </div>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">
                {{ t('billing::prices.admin.versions') }}
            </h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::prices.admin.version') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::prices.admin.status') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::prices.admin.rows') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::prices.admin.valid_from') }}
                            </th>
                            <th class="px-4 py-2 font-medium">
                                {{ t('billing::prices.admin.created_at') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in versions"
                            :key="row.version"
                            class="border-t"
                        >
                            <td class="px-4 py-2 font-medium">
                                v{{ row.version }}
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full border px-2 py-0.5 text-xs"
                                >
                                    {{
                                        t(
                                            `billing::prices.admin.statuses.${row.status}`,
                                        )
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ row.rows }}</td>
                            <td class="px-4 py-2 text-muted-foreground">
                                {{
                                    row.valid_from
                                        ? formatDate(row.valid_from)
                                        : '—'
                                }}
                            </td>
                            <td class="px-4 py-2 text-muted-foreground">
                                {{
                                    row.created_at
                                        ? formatDate(row.created_at)
                                        : '—'
                                }}
                            </td>
                        </tr>
                        <tr v-if="versions.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                {{ t('billing::prices.admin.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <form
            v-if="items.length > 0 && active_version !== null"
            class="flex flex-col gap-4"
            @submit.prevent="submit"
        >
            <div>
                <h2 class="text-lg font-medium">
                    {{ t('billing::prices.admin.new_title') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('billing::prices.admin.new_description') }}
                </p>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-3 py-2 font-medium">
                                {{ t('billing::prices.admin.item') }}
                            </th>
                            <th
                                v-for="currency in currencies"
                                :key="currency"
                                class="px-3 py-2 font-medium"
                            >
                                {{ currency }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ t('billing::prices.admin.monthly') }} /
                                    {{ t('billing::prices.admin.yearly') }}
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in items"
                            :key="item.key"
                            class="border-t align-top"
                        >
                            <th class="px-3 py-2 text-left font-medium">
                                {{ itemName(item) }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{
                                        t(`billing::prices.admin.${item.type}`)
                                    }}
                                </span>
                            </th>
                            <td
                                v-for="currency in currencies"
                                :key="currency"
                                class="px-3 py-2"
                            >
                                <div class="flex gap-1">
                                    <template
                                        v-for="cycle in [
                                            'monthly',
                                            'yearly',
                                        ] as Cycle[]"
                                        :key="cycle"
                                    >
                                        <div class="flex flex-col">
                                            <input
                                                v-model="
                                                    form.prices[item.key][
                                                        currency
                                                    ][cycle]
                                                "
                                                type="text"
                                                inputmode="decimal"
                                                class="h-9 w-24 rounded-lg border px-2 text-sm"
                                                :aria-label="`${itemName(item)} ${currency} ${t(`billing::prices.admin.${cycle}`)}`"
                                            />
                                            <span
                                                v-if="
                                                    fieldError(
                                                        item,
                                                        currency,
                                                        cycle,
                                                    )
                                                "
                                                class="mt-0.5 max-w-24 text-xs text-destructive"
                                                role="alert"
                                            >
                                                {{
                                                    fieldError(
                                                        item,
                                                        currency,
                                                        cycle,
                                                    )
                                                }}
                                            </span>
                                        </div>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <label class="flex max-w-xl flex-col gap-1 text-sm">
                <span class="font-medium">
                    {{ t('billing::prices.admin.reason') }}
                </span>
                <textarea
                    v-model="form.reason"
                    rows="2"
                    class="rounded-lg border px-3 py-2"
                />
                <span
                    v-if="form.errors.reason"
                    class="text-xs text-destructive"
                    role="alert"
                >
                    {{ form.errors.reason }}
                </span>
            </label>

            <div>
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ t('billing::prices.admin.submit') }}
                </button>
            </div>
        </form>
    </div>
</template>
