<script setup lang="ts" generic="Row extends Record<string, unknown>">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Columns3,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DensityToggle from '@/components/DensityToggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';

export type DataColumn<R> = {
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'right';
    hideBelow?: 'sm' | 'md' | 'lg' | 'xl';
    defaultHidden?: boolean;
    required?: boolean;
    class?: string;
    sortValue?: (row: R) => string | number | null;
};

export type SortState = { key: string; direction: 'asc' | 'desc' };

const props = withDefaults(
    defineProps<{
        columns: DataColumn<Row>[];
        rows: Row[];
        rowKey: string | ((row: Row) => string | number);
        caption: string;
        loading?: boolean;
        perPage?: number;
        total?: number;
        storageKey?: string;
        expandable?: boolean;
        emptyTitle?: string;
        emptyDescription?: string;
        toolbar?: boolean;
    }>(),
    {
        loading: false,
        perPage: 10,
        expandable: false,
        toolbar: true,
    },
);

const page = defineModel<number>('page', { default: 1 });
const sort = defineModel<SortState | null>('sort', { default: null });

const { t } = useI18n();

const storageName = computed(() =>
    props.storageKey ? `ft.table.${props.storageKey}` : null,
);

function readHidden(): Set<string> {
    const fallback = new Set(
        props.columns
            .filter((column) => column.defaultHidden)
            .map((column) => column.key),
    );

    if (!storageName.value || typeof window === 'undefined') {
        return fallback;
    }

    try {
        const stored = window.localStorage.getItem(storageName.value);

        return stored ? new Set(JSON.parse(stored) as string[]) : fallback;
    } catch {
        return fallback;
    }
}

const hidden = ref<Set<string>>(readHidden());
const expanded = ref<Set<string | number>>(new Set());

const visibleColumns = computed(() =>
    props.columns.filter((column) => !hidden.value.has(column.key)),
);

const chooserColumns = computed(() =>
    props.columns.filter((column) => !column.required),
);

function setColumnVisible(key: string, visible: boolean): void {
    const next = new Set(hidden.value);

    if (visible) {
        next.delete(key);
    } else {
        next.add(key);
    }

    hidden.value = next;

    if (storageName.value) {
        window.localStorage.setItem(
            storageName.value,
            JSON.stringify([...next]),
        );
    }
}

function keyOf(row: Row): string | number {
    return typeof props.rowKey === 'function'
        ? props.rowKey(row)
        : (row[props.rowKey] as string | number);
}

function valueOf(row: Row, column: DataColumn<Row>): unknown {
    return column.sortValue ? column.sortValue(row) : row[column.key];
}

const serverMode = computed(() => props.total !== undefined);

const sortedRows = computed(() => {
    if (serverMode.value || !sort.value) {
        return props.rows;
    }

    const column = props.columns.find((entry) => entry.key === sort.value?.key);

    if (!column) {
        return props.rows;
    }

    const factor = sort.value.direction === 'asc' ? 1 : -1;

    return [...props.rows].sort((left, right) => {
        const a = valueOf(left, column);
        const b = valueOf(right, column);

        if (a === b) {
            return 0;
        }

        if (a === null || a === undefined) {
            return 1;
        }

        if (b === null || b === undefined) {
            return -1;
        }

        if (typeof a === 'number' && typeof b === 'number') {
            return (a - b) * factor;
        }

        return (
            String(a).localeCompare(String(b), undefined, { numeric: true }) *
            factor
        );
    });
});

const totalRows = computed(() => props.total ?? props.rows.length);
const pageCount = computed(() =>
    Math.max(1, Math.ceil(totalRows.value / props.perPage)),
);

const pageRows = computed(() => {
    if (serverMode.value) {
        return sortedRows.value;
    }

    const start = (page.value - 1) * props.perPage;

    return sortedRows.value.slice(start, start + props.perPage);
});

const from = computed(() =>
    totalRows.value === 0 ? 0 : (page.value - 1) * props.perPage + 1,
);
const to = computed(() =>
    Math.min(totalRows.value, page.value * props.perPage),
);

watch(
    () => props.rows.length,
    () => {
        if (page.value > pageCount.value) {
            page.value = pageCount.value;
        }
    },
);

function toggleSort(column: DataColumn<Row>): void {
    if (!column.sortable) {
        return;
    }

    if (sort.value?.key !== column.key) {
        sort.value = { key: column.key, direction: 'asc' };
    } else if (sort.value.direction === 'asc') {
        sort.value = { key: column.key, direction: 'desc' };
    } else {
        sort.value = null;
    }

    page.value = 1;
}

function ariaSort(
    column: DataColumn<Row>,
): 'ascending' | 'descending' | 'none' | undefined {
    if (!column.sortable) {
        return undefined;
    }

    if (sort.value?.key !== column.key) {
        return 'none';
    }

    return sort.value.direction === 'asc' ? 'ascending' : 'descending';
}

function toggleExpanded(row: Row): void {
    const key = keyOf(row);
    const next = new Set(expanded.value);

    if (next.has(key)) {
        next.delete(key);
    } else {
        next.add(key);
    }

    expanded.value = next;
}

const responsive: Record<string, string> = {
    sm: 'hidden sm:table-cell',
    md: 'hidden md:table-cell',
    lg: 'hidden lg:table-cell',
    xl: 'hidden xl:table-cell',
};

function cellClass(column: DataColumn<Row>): string {
    return [
        column.align === 'right' ? 'text-right' : '',
        column.hideBelow ? responsive[column.hideBelow] : '',
        column.class ?? '',
    ].join(' ');
}

const skeletonRows = computed(() =>
    Array.from({ length: Math.min(props.perPage, 5) }),
);
const colspan = computed(
    () => visibleColumns.value.length + (props.expandable ? 1 : 0),
);
</script>

<template>
    <div class="space-y-3" data-slot="data-table">
        <div
            v-if="toolbar"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <div class="flex flex-wrap items-center gap-2">
                <slot name="toolbar" />
            </div>
            <div class="flex items-center gap-2">
                <DropdownMenu v-if="chooserColumns.length > 0">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="sm"
                            data-test="column-chooser"
                        >
                            <Columns3 aria-hidden="true" />
                            <span class="hidden sm:inline">{{
                                t('ui.table.columns')
                            }}</span>
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="min-w-48">
                        <DropdownMenuLabel>{{
                            t('ui.table.columns')
                        }}</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuCheckboxItem
                            v-for="column in chooserColumns"
                            :key="column.key"
                            :model-value="!hidden.has(column.key)"
                            @select.prevent
                            @update:model-value="
                                setColumnVisible(column.key, Boolean($event))
                            "
                        >
                            {{ column.label }}
                        </DropdownMenuCheckboxItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <DensityToggle />
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border bg-card shadow-card">
            <Table>
                <caption class="sr-only">
                    {{ caption }}
                </caption>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead v-if="expandable" class="w-10">
                            <span class="sr-only">{{
                                t('ui.table.details')
                            }}</span>
                        </TableHead>
                        <TableHead
                            v-for="column in visibleColumns"
                            :key="column.key"
                            :aria-sort="ariaSort(column)"
                            :class="cellClass(column)"
                        >
                            <button
                                v-if="column.sortable"
                                type="button"
                                class="-mx-1.5 inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 font-medium hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                                :class="
                                    column.align === 'right'
                                        ? 'flex-row-reverse'
                                        : ''
                                "
                                :title="
                                    t('ui.table.sort_by', {
                                        column: column.label,
                                    })
                                "
                                @click="toggleSort(column)"
                            >
                                {{ column.label }}
                                <ArrowUp
                                    v-if="
                                        sort?.key === column.key &&
                                        sort.direction === 'asc'
                                    "
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort?.key === column.key"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown
                                    v-else
                                    class="size-3.5 opacity-50"
                                    aria-hidden="true"
                                />
                            </button>
                            <template v-else>{{ column.label }}</template>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <template v-if="loading">
                        <TableRow
                            v-for="(_, index) in skeletonRows"
                            :key="`skeleton-${index}`"
                        >
                            <TableCell v-if="expandable" />
                            <TableCell
                                v-for="column in visibleColumns"
                                :key="column.key"
                                :class="cellClass(column)"
                            >
                                <Skeleton class="h-4 w-full max-w-32" />
                            </TableCell>
                        </TableRow>
                    </template>
                    <TableRow
                        v-else-if="pageRows.length === 0"
                        class="hover:bg-transparent"
                    >
                        <TableCell :colspan="colspan" class="p-0">
                            <slot name="empty">
                                <EmptyState
                                    :title="
                                        emptyTitle ?? t('ui.table.empty.title')
                                    "
                                    :description="emptyDescription"
                                />
                            </slot>
                        </TableCell>
                    </TableRow>
                    <template v-else>
                        <template v-for="row in pageRows" :key="keyOf(row)">
                            <TableRow>
                                <TableCell v-if="expandable" class="w-10 pr-0">
                                    <button
                                        type="button"
                                        class="flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                                        :aria-expanded="
                                            expanded.has(keyOf(row))
                                        "
                                        :aria-label="t('ui.table.details')"
                                        @click="toggleExpanded(row)"
                                    >
                                        <ChevronRight
                                            class="size-4 transition-transform"
                                            :class="
                                                expanded.has(keyOf(row))
                                                    ? 'rotate-90'
                                                    : ''
                                            "
                                            aria-hidden="true"
                                        />
                                    </button>
                                </TableCell>
                                <TableCell
                                    v-for="column in visibleColumns"
                                    :key="column.key"
                                    :class="cellClass(column)"
                                >
                                    <slot
                                        :name="`cell-${column.key}`"
                                        :row="row"
                                        :value="row[column.key]"
                                    >
                                        {{ row[column.key] }}
                                    </slot>
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-if="expandable && expanded.has(keyOf(row))"
                                class="bg-muted/30 hover:bg-muted/30"
                            >
                                <TableCell :colspan="colspan">
                                    <slot name="expanded" :row="row" />
                                </TableCell>
                            </TableRow>
                        </template>
                    </template>
                </TableBody>
            </Table>
        </div>

        <div
            v-if="!loading && totalRows > perPage"
            class="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
        >
            <p class="tabular" aria-live="polite">
                {{ t('ui.table.showing', { from, to, total: totalRows }) }}
            </p>
            <div class="flex items-center gap-1">
                <Button
                    variant="outline"
                    size="icon-sm"
                    :disabled="page <= 1"
                    :aria-label="t('ui.table.previous')"
                    @click="page = page - 1"
                >
                    <ChevronLeft aria-hidden="true" />
                </Button>
                <span class="px-2 tabular">{{
                    t('ui.table.page', { page, pages: pageCount })
                }}</span>
                <Button
                    variant="outline"
                    size="icon-sm"
                    :disabled="page >= pageCount"
                    :aria-label="t('ui.table.next')"
                    @click="page = page + 1"
                >
                    <ChevronRight aria-hidden="true" />
                </Button>
            </div>
        </div>
    </div>
</template>
