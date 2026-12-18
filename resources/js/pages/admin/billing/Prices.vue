<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import { store as pricesStore } from '@/routes/admin/billing/prices';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import PriceDraftPanel from '@/components/billing/PriceDraftPanel.vue';
import type { DraftRow } from '@/components/billing/PriceDraftPanel.vue';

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
    status: 'draft' | 'active' | 'retired' | 'discarded';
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
    drafts: DraftRow[];
    activation_enabled: boolean;
}>();

const { t, locale, formatDate } = useI18n();

const form = useForm<{ reason: string; prices: Matrix }>({
    reason: '',
    prices: JSON.parse(JSON.stringify(props.active_prices)) as Matrix,
});

function itemName(item: PriceItem): string {
    return locale.value === 'hu' ? item.name_hu : item.name_en;
}

function itemNameByKey(key: string): string {
    const item = props.items.find((candidate) => candidate.key === key);

    return item ? itemName(item) : key;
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

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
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
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('billing::prices.admin.version') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::prices.admin.status') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::prices.admin.rows') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::prices.admin.valid_from') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::prices.admin.created_at') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in versions" :key="row.version">
                            <TableCell class="font-medium">
                                v{{ row.version }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded-full border px-2 py-0.5 text-xs"
                                >
                                    {{
                                        t(
                                            `billing::prices.admin.statuses.${row.status}`,
                                        )
                                    }}
                                </span>
                            </TableCell>
                            <TableCell>{{ row.rows }}</TableCell>
                            <TableCell class="text-muted-foreground">
                                {{
                                    row.valid_from
                                        ? formatDate(row.valid_from)
                                        : '—'
                                }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{
                                    row.created_at
                                        ? formatDate(row.created_at)
                                        : '—'
                                }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="versions.length === 0">
                            <TableCell
                                colspan="5"
                                class="text-center text-muted-foreground"
                            >
                                {{ t('billing::prices.admin.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </section>

        <PriceDraftPanel
            v-for="draft in drafts"
            :key="draft.version"
            :draft="draft"
            :enabled="activation_enabled"
            :item-name="itemNameByKey"
        />

        <PageSection
            as="form"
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

            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('billing::prices.admin.item') }}
                            </TableHead>
                            <TableHead
                                v-for="currency in currencies"
                                :key="currency"
                            >
                                {{ currency }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ t('billing::prices.admin.monthly') }} /
                                    {{ t('billing::prices.admin.yearly') }}
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="item in items"
                            :key="item.key"
                            class="align-top"
                        >
                            <TableHead>
                                {{ itemName(item) }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{
                                        t(`billing::prices.admin.${item.type}`)
                                    }}
                                </span>
                            </TableHead>
                            <TableCell
                                v-for="currency in currencies"
                                :key="currency"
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
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>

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
        </PageSection>
    </PageContainer>
</template>
