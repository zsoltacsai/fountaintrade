<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FeedPromotionCell from '@/components/channels/FeedPromotionCell.vue';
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

type Row = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    price: string | null;
    in_feed: boolean;
    reasons: string[];
    warnings: string[];
    promotion: {
        price: string;
        currency: string;
        starts_at: string | null;
        ends_at: string | null;
        active: boolean;
    } | null;
};

const props = defineProps<{
    profile: {
        id: number;
        name: string;
        scope: string;
        category_ids: number[];
    };
    rows: Row[];
    next_cursor: number | null;
    summary: {
        in_feed: number;
        left_out: number;
        total: number;
        problems: number | null;
        warnings: number | null;
    };
    categories: { id: number; name: string }[];
    filters: {
        term: string | null;
        category: number | null;
        problems: boolean;
    };
    can_manage: boolean;
}>();

const { t } = useI18n();

const base = computed(() => `/app/channels/feeds/${props.profile.id}`);
const selected = ref<number[]>([]);

const filterForm = useForm({
    term: props.filters.term ?? '',
    category:
        props.filters.category === null ? '' : String(props.filters.category),
    problems: props.filters.problems,
});

const reasonLabels = computed<Record<string, string>>(() => ({
    not_selected: t('channels-feeds::feeds.products.reasons.not_selected'),
    inactive: t('channels-feeds::feeds.products.reasons.inactive'),
    sku_missing: t('channels-feeds::feeds.products.reasons.sku_missing'),
    sku_too_long: t('channels-feeds::feeds.products.reasons.sku_too_long'),
    no_price: t('channels-feeds::feeds.products.reasons.no_price'),
    wrong_currency: t('channels-feeds::feeds.products.reasons.wrong_currency'),
    bad_price: t('channels-feeds::feeds.products.reasons.bad_price'),
    out_of_stock: t('channels-feeds::feeds.products.reasons.out_of_stock'),
    meta_needs_brand_or_gtin: t(
        'channels-feeds::feeds.products.reasons.meta_needs_brand_or_gtin',
    ),
    no_name: t('channels-feeds::feeds.products.reasons.no_name'),
    pepita_missing_description: t(
        'channels-feeds::feeds.products.reasons.pepita_missing_description',
    ),
    pepita_missing_category: t(
        'channels-feeds::feeds.products.reasons.pepita_missing_category',
    ),
    pepita_missing_vat: t(
        'channels-feeds::feeds.products.reasons.pepita_missing_vat',
    ),
    no_gtin: t('channels-feeds::feeds.products.warning_labels.no_gtin'),
}));

const label = (code: string) => reasonLabels.value[code] ?? code;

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

const applyFilters = () => {
    selected.value = [];
    router.get(`${base.value}/products`, query(), { preserveScroll: true });
};

const toggleProblems = () => {
    filterForm.problems = !filterForm.problems;
    applyFilters();
};

const clearFilters = () => {
    filterForm.reset();
    selected.value = [];
    router.get(`${base.value}/products`, {}, { preserveScroll: true });
};

const nextPage = () => {
    selected.value = [];
    router.get(`${base.value}/products`, query(props.next_cursor), {
        preserveScroll: false,
    });
};

const toggle = (id: number) => {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id];
};

const allOnPage = computed(
    () =>
        props.rows.length > 0 &&
        props.rows.every((row) => selected.value.includes(row.id)),
);

const togglePage = () => {
    selected.value = allOnPage.value ? [] : props.rows.map((row) => row.id);
};

const applySelected = (action: 'add' | 'remove') => {
    if (selected.value.length === 0) {
        return;
    }

    router.post(
        `${base.value}/selection`,
        { action, product_ids: selected.value },
        { preserveScroll: true, onSuccess: () => (selected.value = []) },
    );
};

const applyMatching = (action: 'add' | 'remove' | 'reset') => {
    if (
        !window.confirm(
            t('channels-feeds::feeds.products.actions.confirm_matching'),
        )
    ) {
        return;
    }

    router.post(
        `${base.value}/selection/filter`,
        {
            action,
            term: filterForm.term === '' ? null : filterForm.term,
            category_id:
                filterForm.category === '' ? null : Number(filterForm.category),
        },
        { preserveScroll: true },
    );
};

const scopeForm = useForm({
    scope: props.profile.scope,
    category_ids: [...props.profile.category_ids],
});

const saveScope = () =>
    scopeForm.post(`${base.value}/scope`, { preserveScroll: true });
</script>

<template>
    <Head :title="t('channels-feeds::feeds.products.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('channels-feeds::feeds.products.title')"
            :description="
                t('channels-feeds::feeds.products.description', {
                    name: profile.name,
                })
            "
        />

        <PageSection
            as="div"
            class="grid grid-cols-2 gap-4 text-center sm:grid-cols-4"
            data-test="feed-summary"
        >
            <div>
                <p class="text-2xl font-semibold" data-test="summary-in-feed">
                    {{ summary.in_feed }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.products.summary.in_feed') }}
                </p>
            </div>
            <div>
                <p class="text-2xl font-semibold" data-test="summary-left-out">
                    {{ summary.left_out }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.products.summary.left_out') }}
                </p>
            </div>
            <div v-if="summary.problems !== null">
                <p
                    class="text-2xl font-semibold"
                    :class="summary.problems > 0 ? 'text-destructive' : ''"
                    data-test="summary-problems"
                >
                    {{ summary.problems }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.products.summary.problems') }}
                </p>
            </div>
            <div>
                <p class="text-2xl font-semibold" data-test="summary-total">
                    {{ summary.total }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.products.summary.total') }}
                </p>
            </div>
        </PageSection>

        <p
            v-if="summary.warnings"
            class="text-sm text-muted-foreground"
            data-test="summary-warnings"
        >
            {{ summary.warnings }}
            {{ t('channels-feeds::feeds.products.summary.warnings') }}
        </p>

        <PageSection
            v-if="can_manage"
            as="form"
            class="flex flex-col gap-3"
            data-test="feed-scope"
            @submit.prevent="saveScope"
        >
            <h2 class="text-base font-medium">
                {{ t('channels-feeds::feeds.products.scope.title') }}
            </h2>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="scopeForm.scope" type="radio" value="all" />
                {{ t('channels-feeds::feeds.scope.all') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="scopeForm.scope"
                    type="radio"
                    value="selected"
                />
                {{ t('channels-feeds::feeds.scope.selected') }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{
                    scopeForm.scope === 'all'
                        ? t('channels-feeds::feeds.products.scope.all_hint')
                        : t(
                              'channels-feeds::feeds.products.scope.selected_hint',
                          )
                }}
            </p>
            <div v-if="scopeForm.scope === 'all'" class="grid gap-2">
                <Label>{{
                    t('channels-feeds::feeds.products.scope.categories')
                }}</Label>
                <div class="flex flex-wrap gap-x-4 gap-y-1">
                    <label
                        v-for="category in categories"
                        :key="category.id"
                        class="flex items-center gap-1 text-sm"
                    >
                        <input
                            v-model="scopeForm.category_ids"
                            type="checkbox"
                            :value="category.id"
                        />
                        {{ category.name }}
                    </label>
                </div>
            </div>
            <div>
                <Button type="submit" :disabled="scopeForm.processing">
                    {{ t('channels-feeds::feeds.products.scope.save') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            class="flex flex-wrap items-end gap-3"
            data-test="feed-filters"
            @submit.prevent="applyFilters"
        >
            <div class="grid min-w-48 flex-1 gap-1">
                <Label for="feed-term">{{
                    t('channels-feeds::feeds.products.filters.term')
                }}</Label>
                <Input
                    id="feed-term"
                    v-model="filterForm.term"
                    maxlength="120"
                />
            </div>
            <div class="grid gap-1">
                <Label for="feed-category">{{
                    t('channels-feeds::feeds.products.filters.category')
                }}</Label>
                <select
                    id="feed-category"
                    v-model="filterForm.category"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="">
                        {{
                            t(
                                'channels-feeds::feeds.products.filters.all_categories',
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
                {{ t('channels-feeds::feeds.products.filters.apply') }}
            </Button>
            <Button
                v-if="summary.problems !== null"
                type="button"
                variant="outline"
                data-test="filter-problems"
                @click="toggleProblems"
            >
                {{
                    filterForm.problems
                        ? t(
                              'channels-feeds::feeds.products.filters.problems_all',
                          )
                        : t(
                              'channels-feeds::feeds.products.filters.problems_only',
                          )
                }}
            </Button>
            <Button type="button" variant="outline" @click="clearFilters">
                {{ t('channels-feeds::feeds.products.filters.reset') }}
            </Button>
        </PageSection>

        <div
            v-if="can_manage"
            class="flex flex-wrap gap-2"
            data-test="feed-bulk"
        >
            <Button
                type="button"
                size="sm"
                :disabled="selected.length === 0"
                data-test="bulk-add-selected"
                @click="applySelected('add')"
            >
                {{ t('channels-feeds::feeds.products.actions.add_selected') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="selected.length === 0"
                data-test="bulk-remove-selected"
                @click="applySelected('remove')"
            >
                {{
                    t('channels-feeds::feeds.products.actions.remove_selected')
                }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-add-matching"
                @click="applyMatching('add')"
            >
                {{ t('channels-feeds::feeds.products.actions.add_matching') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-remove-matching"
                @click="applyMatching('remove')"
            >
                {{
                    t('channels-feeds::feeds.products.actions.remove_matching')
                }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-reset-matching"
                @click="applyMatching('reset')"
            >
                {{ t('channels-feeds::feeds.products.actions.reset_matching') }}
            </Button>
        </div>

        <p v-if="filters.problems" class="text-sm" data-test="problems-hint">
            {{ t('channels-feeds::feeds.products.problems_hint') }}
        </p>

        <p v-if="rows.length === 0" class="text-sm" data-test="products-empty">
            {{ t('channels-feeds::feeds.products.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead v-if="can_manage" class="w-10">
                            <input
                                type="checkbox"
                                :checked="allOnPage"
                                :aria-label="
                                    t(
                                        'channels-feeds::feeds.products.columns.select',
                                    )
                                "
                                data-test="select-page"
                                @change="togglePage"
                            />
                        </TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.products.columns.sku')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.products.columns.name')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.products.columns.category')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.products.columns.price')
                        }}</TableHead>
                        <TableHead>{{
                            t(
                                'channels-feeds::feeds.products.columns.promotion',
                            )
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.products.columns.status')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="row in rows"
                        :key="row.id"
                        data-test="product-row"
                    >
                        <TableCell v-if="can_manage">
                            <input
                                type="checkbox"
                                :checked="selected.includes(row.id)"
                                :aria-label="row.sku"
                                @change="toggle(row.id)"
                            />
                        </TableCell>
                        <TableCell>{{ row.sku }}</TableCell>
                        <TableCell>{{ row.name }}</TableCell>
                        <TableCell>{{ row.category ?? '' }}</TableCell>
                        <TableCell>{{ row.price ?? '' }}</TableCell>
                        <TableCell>
                            <FeedPromotionCell
                                :key="`${row.id}-${row.promotion?.price ?? ''}`"
                                :product-id="row.id"
                                :promotion="row.promotion"
                                :can-manage="can_manage"
                            />
                        </TableCell>
                        <TableCell data-test="product-status">
                            <p v-if="row.in_feed" class="text-sm">
                                {{ t('channels-feeds::feeds.products.ok') }}
                            </p>
                            <ul
                                v-if="row.reasons.length > 0"
                                class="text-sm text-destructive"
                            >
                                <li v-for="code in row.reasons" :key="code">
                                    {{ label(code) }}
                                </li>
                            </ul>
                            <ul
                                v-if="row.warnings.length > 0"
                                class="text-xs text-muted-foreground"
                            >
                                <li v-for="code in row.warnings" :key="code">
                                    {{ label(code) }}
                                </li>
                            </ul>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <div class="flex flex-wrap items-center gap-4">
            <Button
                v-if="next_cursor !== null"
                type="button"
                variant="outline"
                data-test="products-next"
                @click="nextPage"
            >
                {{ t('channels-feeds::feeds.products.actions.next') }}
            </Button>
            <Link href="/app/channels/feeds" class="text-sm underline">
                {{ t('channels-feeds::feeds.products.back') }}
            </Link>
            <Link
                href="/app/channels/products"
                class="text-sm underline"
                data-test="all-channels-link"
            >
                {{ t('channels::channels.overview.products_link') }}
            </Link>
        </div>
    </PageContainer>
</template>
