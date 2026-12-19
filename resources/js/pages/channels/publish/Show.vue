<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
    selected: boolean;
    state: string;
    reasons: string[];
};

type Summary = {
    total: number;
    selected: number;
    to_create: number;
    to_update: number;
    pending: number;
    problems: number;
    matched: number;
    left_out: number;
    exact: boolean;
};

type StartResponse = {
    requested: number;
    next_cursor: number | null;
    result: Record<string, number>;
    summary: Summary;
};

const props = defineProps<{
    connection: {
        id: number;
        name: string;
        scope: string;
        category_ids: number[];
        auto: boolean;
    };
    rows: Row[];
    next_cursor: number | null;
    summary: Summary;
    categories: { id: number; name: string }[];
    filters: {
        term: string | null;
        category: number | null;
        problems: boolean;
    };
    can_manage: boolean;
}>();

const { t } = useI18n();

const base = computed(() => `/app/channels/connections/${props.connection.id}`);
const selected = ref<number[]>([]);

const filterForm = useForm({
    term: props.filters.term ?? '',
    category:
        props.filters.category === null ? '' : String(props.filters.category),
    problems: props.filters.problems,
});

const stateLabels = computed<Record<string, string>>(() => ({
    none: t('channels::channels.publish.states.none'),
    publishing: t('channels::channels.publish.states.publishing'),
    on_shop: t('channels::channels.publish.states.on_shop'),
    matched: t('channels::channels.publish.states.matched'),
    conflict: t('channels::channels.publish.states.conflict'),
    broken: t('channels::channels.publish.states.broken'),
    excluded: t('channels::channels.publish.states.excluded'),
    sku_missing: t('channels::channels.publish.states.sku_missing'),
}));

const reasonLabels = computed<Record<string, string>>(() => ({
    not_selected: t('channels::channels.publish.reasons.not_selected'),
    sku_missing: t('channels::channels.publish.reasons.sku_missing'),
    sku_taken: t('channels::channels.publish.reasons.sku_taken'),
    sku_ambiguous: t('channels::channels.publish.reasons.sku_ambiguous'),
    publish_key_conflict: t(
        'channels::channels.publish.reasons.publish_key_conflict',
    ),
    image_rejected: t('channels::channels.publish.reasons.image_rejected'),
    conflict: t('channels::channels.publish.reasons.conflict'),
    broken: t('channels::channels.publish.reasons.broken'),
}));

const stateLabel = (code: string) => stateLabels.value[code] ?? code;
const reasonLabel = (code: string) =>
    reasonLabels.value[code] ?? reasonLabels.value.conflict;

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
    router.get(`${base.value}/publish/rules`, query(), {
        preserveScroll: true,
    });
};

const toggleProblems = () => {
    filterForm.problems = !filterForm.problems;
    applyFilters();
};

const clearFilters = () => {
    filterForm.reset();
    selected.value = [];
    router.get(`${base.value}/publish/rules`, {}, { preserveScroll: true });
};

const nextPage = () => {
    selected.value = [];
    router.get(`${base.value}/publish/rules`, query(props.next_cursor));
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
        `${base.value}/publish/selection`,
        { action, product_ids: selected.value },
        { preserveScroll: true, onSuccess: () => (selected.value = []) },
    );
};

const applyMatching = (action: 'add' | 'remove' | 'reset') => {
    if (
        !window.confirm(
            t('channels::channels.publish.actions.confirm_matching'),
        )
    ) {
        return;
    }

    router.post(
        `${base.value}/publish/selection/filter`,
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
    scope: props.connection.scope,
    category_ids: [...props.connection.category_ids],
});

const saveScope = () =>
    scopeForm.post(`${base.value}/publish/scope`, { preserveScroll: true });

const autoForm = useForm({ auto: props.connection.auto });

const saveAuto = () =>
    autoForm.post(`${base.value}/publish/auto`, { preserveScroll: true });

const startHttp = useHttp<{ after: number | null }, StartResponse>({
    after: null,
});
const running = ref(false);
const processed = ref(0);
const outcome = ref<{
    reserved: number;
    refreshed: number;
    conflicts: number;
} | null>(null);

const expected = computed(
    () =>
        props.summary.to_create +
        props.summary.to_update +
        props.summary.pending,
);

const startSync = async () => {
    if (!window.confirm(t('channels::channels.publish.start.confirm'))) {
        return;
    }

    running.value = true;
    processed.value = 0;
    outcome.value = { reserved: 0, refreshed: 0, conflicts: 0 };
    startHttp.after = null;

    try {
        for (;;) {
            const response = await startHttp.post(
                `${base.value}/publish/start`,
            );

            processed.value += response.requested;
            outcome.value = {
                reserved:
                    (outcome.value?.reserved ?? 0) +
                    (response.result.reserved ?? 0),
                refreshed:
                    (outcome.value?.refreshed ?? 0) +
                    (response.result.refreshed ?? 0),
                conflicts:
                    (outcome.value?.conflicts ?? 0) +
                    (response.result.conflicts ?? 0),
            };

            if (response.next_cursor === null) {
                break;
            }

            startHttp.after = response.next_cursor;
        }
    } catch {
        outcome.value = null;
    } finally {
        running.value = false;
        router.reload();
    }
};
</script>

<template>
    <Head :title="t('channels::channels.publish.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('channels::channels.publish.title')"
            :description="
                t('channels::channels.publish.description', {
                    name: connection.name,
                })
            "
        />

        <PageSection
            as="div"
            class="grid grid-cols-2 gap-4 text-center sm:grid-cols-4"
            data-test="publish-summary"
        >
            <div>
                <p class="text-2xl font-semibold" data-test="summary-selected">
                    {{ summary.selected }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels::channels.publish.summary.selected') }}
                </p>
            </div>
            <div>
                <p class="text-2xl font-semibold" data-test="summary-create">
                    {{ summary.to_create }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels::channels.publish.summary.to_create') }}
                </p>
            </div>
            <div>
                <p class="text-2xl font-semibold" data-test="summary-update">
                    {{ summary.to_update }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels::channels.publish.summary.to_update') }}
                </p>
            </div>
            <div>
                <p
                    class="text-2xl font-semibold"
                    :class="summary.problems > 0 ? 'text-destructive' : ''"
                    data-test="summary-problems"
                >
                    {{ summary.problems }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('channels::channels.publish.summary.problems') }}
                </p>
            </div>
        </PageSection>

        <p class="text-xs text-muted-foreground">
            {{ summary.pending }}
            {{ t('channels::channels.publish.summary.pending') }}
            ·
            {{ summary.matched }}
            {{ t('channels::channels.publish.summary.matched') }}
            ·
            {{ summary.total }}
            {{ t('channels::channels.publish.summary.total') }}
        </p>

        <PageSection
            v-if="can_manage"
            as="div"
            class="flex flex-col gap-3"
            data-test="publish-start"
        >
            <h2 class="text-base font-medium">
                {{ t('channels::channels.publish.start.title') }}
            </h2>
            <p class="text-sm">
                {{
                    t('channels::channels.publish.start.intro', {
                        create: summary.to_create,
                        update: summary.to_update,
                    })
                }}
            </p>
            <progress
                v-if="running || outcome !== null"
                class="h-2 w-full"
                :value="processed"
                :max="Math.max(expected, processed, 1)"
                data-test="publish-progress"
            />
            <p v-if="running" class="text-sm" data-test="publish-running">
                {{
                    t('channels::channels.publish.start.running', {
                        count: processed,
                    })
                }}
            </p>
            <p
                v-else-if="outcome !== null"
                class="text-sm"
                data-test="publish-outcome"
            >
                {{
                    t('channels::channels.publish.start.done', {
                        reserved: outcome.reserved,
                        refreshed: outcome.refreshed,
                        conflicts: outcome.conflicts,
                    })
                }}
            </p>
            <div>
                <Button
                    type="button"
                    :disabled="running || expected === 0"
                    data-test="publish-start-button"
                    @click="startSync"
                >
                    {{ t('channels::channels.publish.start.button') }}
                </Button>
            </div>
            <p v-if="expected === 0" class="text-xs text-muted-foreground">
                {{ t('channels::channels.publish.start.nothing') }}
            </p>
        </PageSection>

        <PageSection
            v-if="can_manage"
            as="form"
            class="flex flex-col gap-3"
            data-test="publish-auto"
            @submit.prevent="saveAuto"
        >
            <label class="flex items-center gap-2 text-sm">
                <input v-model="autoForm.auto" type="checkbox" />
                {{ t('channels::channels.publish.auto.label') }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{ t('channels::channels.publish.auto.hint') }}
            </p>
            <div>
                <Button
                    type="submit"
                    size="sm"
                    variant="outline"
                    :disabled="autoForm.processing"
                >
                    {{ t('channels::channels.publish.scope.save') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            v-if="can_manage"
            as="form"
            class="flex flex-col gap-3"
            data-test="publish-scope"
            @submit.prevent="saveScope"
        >
            <h2 class="text-base font-medium">
                {{ t('channels::channels.publish.scope.title') }}
            </h2>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="scopeForm.scope" type="radio" value="all" />
                {{ t('channels::channels.publish.scope.all') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="scopeForm.scope"
                    type="radio"
                    value="selected"
                />
                {{ t('channels::channels.publish.scope.selected') }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{
                    scopeForm.scope === 'all'
                        ? t('channels::channels.publish.scope.all_hint')
                        : t('channels::channels.publish.scope.selected_hint')
                }}
            </p>
            <div v-if="scopeForm.scope === 'all'" class="grid gap-2">
                <Label>{{
                    t('channels::channels.publish.scope.categories')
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
            <p class="text-xs text-muted-foreground">
                {{ t('channels::channels.publish.detach_note') }}
            </p>
            <div>
                <Button type="submit" :disabled="scopeForm.processing">
                    {{ t('channels::channels.publish.scope.save') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            class="flex flex-wrap items-end gap-3"
            data-test="publish-filters"
            @submit.prevent="applyFilters"
        >
            <div class="grid min-w-48 flex-1 gap-1">
                <Label for="publish-term">{{
                    t('channels::channels.publish.filters.term')
                }}</Label>
                <Input
                    id="publish-term"
                    v-model="filterForm.term"
                    maxlength="100"
                />
            </div>
            <div class="grid gap-1">
                <Label for="publish-category">{{
                    t('channels::channels.publish.filters.category')
                }}</Label>
                <select
                    id="publish-category"
                    v-model="filterForm.category"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="">
                        {{
                            t(
                                'channels::channels.publish.filters.all_categories',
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
                {{ t('channels::channels.publish.filters.apply') }}
            </Button>
            <Button
                type="button"
                variant="outline"
                data-test="filter-problems"
                @click="toggleProblems"
            >
                {{
                    filterForm.problems
                        ? t('channels::channels.publish.filters.problems_all')
                        : t('channels::channels.publish.filters.problems_only')
                }}
            </Button>
            <Button type="button" variant="outline" @click="clearFilters">
                {{ t('channels::channels.publish.filters.reset') }}
            </Button>
        </PageSection>

        <div
            v-if="can_manage"
            class="flex flex-wrap gap-2"
            data-test="publish-bulk"
        >
            <Button
                type="button"
                size="sm"
                :disabled="selected.length === 0"
                data-test="bulk-add-selected"
                @click="applySelected('add')"
            >
                {{ t('channels::channels.publish.actions.add_selected') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="selected.length === 0"
                data-test="bulk-remove-selected"
                @click="applySelected('remove')"
            >
                {{ t('channels::channels.publish.actions.remove_selected') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-add-matching"
                @click="applyMatching('add')"
            >
                {{ t('channels::channels.publish.actions.add_matching') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-remove-matching"
                @click="applyMatching('remove')"
            >
                {{ t('channels::channels.publish.actions.remove_matching') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                data-test="bulk-reset-matching"
                @click="applyMatching('reset')"
            >
                {{ t('channels::channels.publish.actions.reset_matching') }}
            </Button>
        </div>

        <p v-if="filters.problems" class="text-sm" data-test="problems-hint">
            {{ t('channels::channels.publish.problems_hint') }}
        </p>

        <p v-if="rows.length === 0" class="text-sm" data-test="products-empty">
            {{ t('channels::channels.publish.empty') }}
        </p>

        <PageSection v-else as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead v-if="can_manage" class="w-10">
                            <input
                                type="checkbox"
                                :checked="allOnPage"
                                :aria-label="
                                    t(
                                        'channels::channels.publish.columns.select',
                                    )
                                "
                                data-test="select-page"
                                @change="togglePage"
                            />
                        </TableHead>
                        <TableHead>{{
                            t('channels::channels.publish.columns.sku')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels::channels.publish.columns.name')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels::channels.publish.columns.category')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels::channels.publish.columns.state')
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
                        <TableCell data-test="product-state">
                            <p class="text-sm">
                                {{ stateLabel(row.state) }}
                            </p>
                            <ul
                                v-if="row.reasons.length > 0"
                                class="text-xs text-destructive"
                            >
                                <li v-for="code in row.reasons" :key="code">
                                    {{ reasonLabel(code) }}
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
                {{ t('channels::channels.publish.actions.next') }}
            </Button>
            <Link :href="base" class="text-sm underline">
                {{ t('channels::channels.publish.back') }}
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
