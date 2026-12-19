<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';
import Heading from '@/components/Heading.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';

type ChannelState = 'in' | 'pending' | 'out' | 'problem' | 'unavailable';

type ChannelStatus = {
    channel: string;
    kind: string;
    name: string;
    state: ChannelState;
    reasons: string[];
    manage_url: string;
};

type Row = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    needs_attention: boolean;
    channels: ChannelStatus[];
};

const props = defineProps<{
    rows: Row[];
    next_cursor: number | null;
    categories: { id: number; name: string }[];
    filters: {
        term: string | null;
        category: number | null;
        problems: boolean;
    };
}>();

const { t } = useI18n();

const filterForm = useForm({
    term: props.filters.term ?? '',
    category:
        props.filters.category === null ? '' : String(props.filters.category),
    problems: props.filters.problems,
});

const stateLabels = computed<Record<ChannelState, string>>(() => ({
    in: t('channels::channels.products.state.in'),
    pending: t('channels::channels.products.state.pending'),
    out: t('channels::channels.products.state.out'),
    problem: t('channels::channels.products.state.problem'),
    unavailable: t('channels::channels.products.state.unavailable'),
}));

const stateClasses: Record<ChannelState, string> = {
    in: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    pending: 'bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
    out: 'bg-muted text-muted-foreground',
    unavailable:
        'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    problem: 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200',
};

const reasonLabels = computed<Record<string, string>>(() => ({
    not_selected: t('channels::channels.products.reasons.not_selected'),
    excluded: t('channels::channels.products.reasons.excluded'),
    conflict: t('channels::channels.products.reasons.conflict'),
    broken: t('channels::channels.products.reasons.broken'),
    sku_missing: t('channels::channels.products.reasons.sku_missing'),
    sku_too_long: t('channels::channels.products.reasons.sku_too_long'),
    waiting_for_publish: t(
        'channels::channels.products.reasons.waiting_for_publish',
    ),
    publishing: t('channels::channels.products.reasons.publishing'),
    not_linked: t('channels::channels.products.reasons.not_linked'),
    source_unavailable: t(
        'channels::channels.products.reasons.source_unavailable',
    ),
    feed_disabled: t('channels::channels.products.reasons.feed_disabled'),
    inactive: t('channels::channels.products.reasons.inactive'),
    no_price: t('channels::channels.products.reasons.no_price'),
    wrong_currency: t('channels::channels.products.reasons.wrong_currency'),
    bad_price: t('channels::channels.products.reasons.bad_price'),
    out_of_stock: t('channels::channels.products.reasons.out_of_stock'),
    no_name: t('channels::channels.products.reasons.no_name'),
    meta_needs_brand_or_gtin: t(
        'channels::channels.products.reasons.meta_needs_brand_or_gtin',
    ),
    pepita_missing_description: t(
        'channels::channels.products.reasons.pepita_missing_description',
    ),
    pepita_missing_category: t(
        'channels::channels.products.reasons.pepita_missing_category',
    ),
    pepita_missing_vat: t(
        'channels::channels.products.reasons.pepita_missing_vat',
    ),
}));

const reasonText = (status: ChannelStatus) =>
    status.reasons.map((code) => reasonLabels.value[code] ?? code).join('; ');

const manageHref = (status: ChannelStatus, row: Row) =>
    `${status.manage_url}?term=${encodeURIComponent(row.sku)}`;

const query = (after?: number | null) => {
    const params: Record<string, string> = {};

    if (filterForm.term !== '') {
        params.term = filterForm.term;
    }

    if (filterForm.category !== '') {
        params.category = filterForm.category;
    }

    if (filterForm.problems) {
        params.problems = '1';
    }

    if (after) {
        params.after = String(after);
    }

    return params;
};

const applyFilters = () =>
    router.get('/app/channels/products', query(), { preserveScroll: true });

const toggleProblems = () => {
    filterForm.problems = !filterForm.problems;
    applyFilters();
};

const clearFilters = () => {
    filterForm.reset();
    router.get('/app/channels/products', {}, { preserveScroll: true });
};

const nextPage = () =>
    router.get('/app/channels/products', query(props.next_cursor), {
        preserveScroll: false,
    });
</script>

<template>
    <Head :title="t('channels::channels.products.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('channels::channels.products.title')"
            :description="t('channels::channels.products.description')"
        />

        <PageSection
            as="form"
            class="flex flex-wrap items-end gap-3"
            data-test="channel-products-filters"
            @submit.prevent="applyFilters"
        >
            <div class="grid min-w-48 flex-1 gap-1">
                <Label for="channel-products-term">{{
                    t('channels::channels.products.filters.term')
                }}</Label>
                <Input
                    id="channel-products-term"
                    v-model="filterForm.term"
                    maxlength="120"
                />
            </div>
            <div class="grid gap-1">
                <Label for="channel-products-category">{{
                    t('channels::channels.products.filters.category')
                }}</Label>
                <select
                    id="channel-products-category"
                    v-model="filterForm.category"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="">
                        {{
                            t(
                                'channels::channels.products.filters.all_categories',
                            )
                        }}
                    </option>
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="String(category.id)"
                    >
                        {{ category.name }}
                    </option>
                </select>
            </div>
            <Button type="submit">
                {{ t('channels::channels.products.filters.apply') }}
            </Button>
            <Button
                type="button"
                variant="outline"
                data-test="channel-products-problems"
                @click="toggleProblems"
            >
                {{
                    filterForm.problems
                        ? t('channels::channels.products.filters.problems_all')
                        : t('channels::channels.products.filters.problems_only')
                }}
            </Button>
            <Button type="button" variant="outline" @click="clearFilters">
                {{ t('channels::channels.products.filters.reset') }}
            </Button>
        </PageSection>

        <p
            v-if="rows.length === 0"
            class="text-sm text-muted-foreground"
            data-test="channel-products-empty"
        >
            {{ t('channels::channels.products.empty') }}
        </p>

        <div v-else class="overflow-x-auto">
            <Table data-test="channel-products-table">
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('channels::channels.products.columns.product')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels::channels.products.columns.channels')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="row in rows"
                        :key="row.id"
                        data-test="channel-products-row"
                    >
                        <TableCell class="align-top">
                            <p class="font-medium">{{ row.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ row.sku }}
                                <template v-if="row.category">
                                    · {{ row.category }}
                                </template>
                            </p>
                        </TableCell>
                        <TableCell>
                            <p
                                v-if="row.channels.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    t('channels::channels.products.no_channels')
                                }}
                            </p>
                            <ul v-else class="flex flex-col gap-1">
                                <li
                                    v-for="status in row.channels"
                                    :key="status.channel"
                                    class="flex flex-wrap items-center gap-2 text-sm"
                                    :data-test="`channel-status-${status.state}`"
                                >
                                    <span
                                        class="rounded px-2 py-0.5 text-xs font-medium"
                                        :class="stateClasses[status.state]"
                                        >{{ stateLabels[status.state] }}</span
                                    >
                                    <Link
                                        :href="manageHref(status, row)"
                                        class="underline-offset-2 hover:underline"
                                        >{{ status.name }}</Link
                                    >
                                    <span
                                        v-if="status.reasons.length > 0"
                                        class="text-xs text-muted-foreground"
                                        >{{ reasonText(status) }}</span
                                    >
                                </li>
                            </ul>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div v-if="next_cursor !== null">
            <Button
                type="button"
                variant="outline"
                data-test="channel-products-next"
                @click="nextPage"
            >
                {{ t('channels::channels.products.next') }}
            </Button>
        </div>

        <ActionLinkBar>
            <ActionLink href="/app/channels">
                {{ t('channels::channels.products.back') }}
            </ActionLink>
        </ActionLinkBar>
    </PageContainer>
</template>
