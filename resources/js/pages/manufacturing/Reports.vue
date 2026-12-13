<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

type Cell = string | number | boolean | null;

const props = defineProps<{
    reports: string[];
    report: string | null;
    columns: string[];
    rows: Record<string, Cell>[];
    truncated: boolean;
    from: string | null;
    to: string | null;
    lot: string | null;
    direction: 'forward' | 'backward';
}>();

const { t } = useI18n();

const from = ref(props.from ?? '');
const to = ref(props.to ?? '');
const lot = ref(props.lot ?? '');
const direction = ref(props.direction);

const isTrace = computed(() => props.report === 'trace');
const usesPeriod = computed(
    () =>
        props.report !== null &&
        props.report !== 'open-orders' &&
        !isTrace.value,
);

const query = computed(() => {
    const params = new URLSearchParams();

    if (usesPeriod.value) {
        if (from.value) params.set('from', from.value);
        if (to.value) params.set('to', to.value);
    }

    if (isTrace.value) {
        if (lot.value) params.set('lot', lot.value);
        params.set('direction', direction.value);
    }

    const text = params.toString();

    return text === '' ? '' : `?${text}`;
});

const run = (): void => {
    router.get(`/app/manufacturing/reports/${props.report}${query.value}`);
};

const display = (value: Cell): string =>
    value === null
        ? ''
        : typeof value === 'boolean'
          ? value
              ? '✓'
              : ''
          : String(value);
</script>

<template>
    <Head :title="t('manufacturing::reports.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6">
        <Heading
            :title="t('manufacturing::reports.title')"
            :description="t('manufacturing::reports.description')"
        />

        <nav class="flex flex-wrap gap-3 text-sm">
            <Link
                v-for="key in reports"
                :key="key"
                :href="`/app/manufacturing/reports/${key}`"
                class="underline"
                :class="{ 'font-semibold': key === report }"
                :data-test="`report-${key}`"
            >
                {{ t(`manufacturing::reports.reports.${key}`) }}
            </Link>
        </nav>

        <form
            v-if="report !== null && report !== 'open-orders'"
            class="flex flex-wrap items-end gap-3 text-sm"
            @submit.prevent="run"
        >
            <template v-if="usesPeriod">
                <label class="flex flex-col gap-1">
                    {{ t('manufacturing::reports.from') }}
                    <input
                        v-model="from"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ t('manufacturing::reports.to') }}
                    <input
                        v-model="to"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
            </template>
            <template v-if="isTrace">
                <label class="flex flex-col gap-1">
                    {{ t('manufacturing::reports.lot') }}
                    <input
                        v-model="lot"
                        type="text"
                        maxlength="64"
                        class="rounded border px-2 py-1"
                        data-test="trace-lot"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ t('manufacturing::reports.direction') }}
                    <select
                        v-model="direction"
                        class="rounded border px-2 py-1"
                    >
                        <option value="forward">
                            {{ t('manufacturing::reports.forward') }}
                        </option>
                        <option value="backward">
                            {{ t('manufacturing::reports.backward') }}
                        </option>
                    </select>
                </label>
            </template>
            <Button type="submit" variant="outline">{{
                t('manufacturing::reports.run')
            }}</Button>
            <Button variant="outline" as-child>
                <a
                    :href="`/app/manufacturing/reports/${report}/export${query}`"
                    >{{ t('manufacturing::reports.export') }}</a
                >
            </Button>
        </form>
        <div v-else-if="report === 'open-orders'">
            <Button variant="outline" as-child>
                <a :href="`/app/manufacturing/reports/${report}/export`">{{
                    t('manufacturing::reports.export')
                }}</a>
            </Button>
        </div>

        <p
            v-if="truncated"
            class="text-sm text-amber-600"
            data-test="trace-truncated"
        >
            {{ t('manufacturing::reports.truncated_note') }}
        </p>

        <p v-if="report === 'cost'" class="text-sm text-muted-foreground">
            {{ t('manufacturing::reports.estimated_note') }}
        </p>

        <template v-if="report !== null">
            <p v-if="rows.length === 0" class="text-sm text-muted-foreground">
                {{ t('manufacturing::reports.empty') }}
            </p>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm" data-test="report-table">
                    <thead>
                        <tr class="border-b text-left">
                            <th
                                v-for="column in columns"
                                :key="column"
                                class="py-2 pr-3"
                            >
                                {{
                                    t(
                                        `manufacturing::reports.columns.${column}`,
                                    )
                                }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in rows"
                            :key="index"
                            class="border-b"
                        >
                            <td
                                v-for="column in columns"
                                :key="column"
                                class="py-2 pr-3"
                            >
                                {{ display(row[column] ?? null) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
