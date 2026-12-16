<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { index as posIndex } from '@/routes/pos';
import {
    index as closingsIndex,
    show as closingShow,
    store as storeClosing,
} from '@/routes/pos/closings';

type LocationOption = {
    id: number;
    name: string;
    code: string;
};

type VatRow = {
    vat_rate_bp: number;
    vat_rate_label: string;
    sales_net_formatted: string;
    sales_vat_formatted: string;
    sales_gross_formatted: string;
    returns_gross_formatted: string;
    net_formatted: string;
    vat_formatted: string;
    gross_formatted: string;
};

type PaymentRow = {
    payment_method: string;
    payment_method_label: string;
    sales_count: number;
    sales_gross_formatted: string;
    returns_count: number;
    returns_gross_formatted: string;
    net_gross_formatted: string;
    net_rounding_formatted: string;
    net_settled_formatted: string;
};

type CashSessionRow = {
    session_id: number;
    register_name: string;
    status: string;
    opening_float_formatted: string;
    expected_cash_formatted: string;
    counted_cash_formatted: string | null;
    difference_formatted: string | null;
};

type ManualLines = {
    sales_line_count: number;
    sales_gross_formatted: string;
    returns_line_count: number;
    returns_gross_formatted: string;
};

type PreviewReport = {
    window: ClosingWindow;
    manual_lines: ManualLines;
    warning: string | null;
    sales_count: number;
    returns_count: number;
    sales_gross_total_formatted: string;
    returns_gross_total_formatted: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    vat_breakdown: VatRow[];
    payment_breakdown: PaymentRow[];
    cash_summary: {
        opening_float_total_formatted: string;
        cash_sales_total_formatted: string;
        cash_in_total_formatted: string;
        cash_out_total_formatted: string;
        expected_cash_total_formatted: string;
        counted_cash_total_formatted: string | null;
        difference_total_formatted: string | null;
        sessions: CashSessionRow[];
    };
};

type ClosingWindow = {
    timezone: string;
    legacy_utc_boundary: boolean;
    starts_at_formatted: string;
    ends_at_formatted: string;
};

type SavedClosing = PreviewReport & {
    id: number;
    closing_date: string;
    location_name: string;
    closed_at: string;
    closed_at_formatted: string;
};

const props = defineProps<{
    filters: {
        date: string;
        from: string;
        to: string;
        location_id: number | null;
    };
    locations: LocationOption[];
    last_finished_date: string;
    preview: PreviewReport;
    closings: SavedClosing[];
    canManageClosings: boolean;
}>();

const { t } = useI18n();

const fromDate = ref(props.filters.from);
const toDate = ref(props.filters.to);
const locationFilter = ref<number | null>(props.filters.location_id);

const closeForm = useForm({
    date:
        props.filters.to < props.last_finished_date
            ? props.filters.to
            : props.last_finished_date,
    location_id: props.filters.location_id,
    note: '',
});

const applyFilter = (): void => {
    router.get(
        closingsIndex.url({
            query: {
                from: fromDate.value,
                to: toDate.value,
                ...(locationFilter.value
                    ? { location_id: locationFilter.value }
                    : {}),
            },
        }),
        {},
        { preserveScroll: true },
    );
};

const submitClosing = (): void => {
    closeForm.post(storeClosing.url(), {
        preserveScroll: true,
        onSuccess: () => closeForm.reset('note'),
    });
};
</script>

<template>
    <Head :title="t('pos::pos.closings.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="t('pos::pos.closings.title')"
                :description="t('pos::pos.closings.description')"
            />
            <Link
                :href="posIndex.url()"
                class="text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.actions.back_to_pos') }}
            </Link>
        </div>

        <form
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-4"
            @submit.prevent="applyFilter"
        >
            <div class="grid gap-2">
                <Label for="closing-from">{{
                    t('pos::pos.closings.filter_from')
                }}</Label>
                <Input id="closing-from" v-model="fromDate" type="date" />
            </div>
            <div class="grid gap-2">
                <Label for="closing-to">{{
                    t('pos::pos.closings.filter_to')
                }}</Label>
                <Input id="closing-to" v-model="toDate" type="date" />
            </div>
            <div class="grid gap-2">
                <Label for="closing-location">{{
                    t('pos::pos.closings.filter_location')
                }}</Label>
                <select
                    id="closing-location"
                    v-model="locationFilter"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('pos::pos.closings.all_locations') }}
                    </option>
                    <option
                        v-for="location in locations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }} ({{ location.code }})
                    </option>
                </select>
            </div>
            <div class="flex items-end justify-end">
                <Button type="submit" variant="outline">
                    {{ t('pos::pos.closings.filter_submit') }}
                </Button>
            </div>
        </form>

        <p
            v-if="preview.warning"
            class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
            role="alert"
        >
            {{ preview.warning }}
        </p>

        <p class="text-sm text-muted-foreground">
            {{
                t(
                    preview.window.legacy_utc_boundary
                        ? 'pos::pos.closings.window_legacy'
                        : 'pos::pos.closings.window',
                    {
                        from: preview.window.starts_at_formatted,
                        to: preview.window.ends_at_formatted,
                        timezone: preview.window.timezone,
                    },
                )
            }}
        </p>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-lg border border-border p-4">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.sales_summary') }}
                </div>
                <div class="mt-1 text-2xl font-semibold">
                    {{ preview.sales_gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{
                        t('pos::pos.closings.transactions_count', {
                            count: preview.sales_count,
                        })
                    }}
                </div>
            </div>
            <div class="rounded-lg border border-border p-4">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.returns_summary') }}
                </div>
                <div class="mt-1 text-2xl font-semibold">
                    {{ preview.returns_gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{
                        t('pos::pos.closings.transactions_count', {
                            count: preview.returns_count,
                        })
                    }}
                </div>
            </div>
            <div class="rounded-lg border border-border p-4">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.closings.net_closing_summary') }}
                </div>
                <div class="mt-1 text-2xl font-semibold">
                    {{ preview.gross_total_formatted }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{ t('pos::pos.totals.net') }}:
                    {{ preview.net_total_formatted }} ·
                    {{ t('pos::pos.totals.vat') }}:
                    {{ preview.vat_total_formatted }}
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.vat_breakdown_title') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.vat_rate') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_gross')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.net') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.vat') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.gross') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in preview.vat_breakdown"
                            :key="row.vat_rate_bp"
                            class="border-t border-border"
                        >
                            <td class="p-3 font-medium">
                                {{ row.vat_rate_label }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.net_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.vat_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.gross_formatted }}
                            </td>
                        </tr>
                        <tr v-if="preview.vat_breakdown.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('pos::pos.closings.empty_vat') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-if="
                preview.manual_lines.sales_line_count > 0 ||
                preview.manual_lines.returns_line_count > 0
            "
            class="flex flex-col gap-3"
        >
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.manual_title') }}
            </h2>
            <div
                class="grid gap-3 rounded-lg border border-border p-4 sm:grid-cols-2"
            >
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.closings.manual_sales') }}
                    </p>
                    <p class="text-lg font-semibold">
                        {{ preview.manual_lines.sales_gross_formatted }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                preview.manual_lines.sales_line_count === 1
                                    ? 'pos::pos.closings.manual_count_one'
                                    : 'pos::pos.closings.manual_count_other',
                                {
                                    count: preview.manual_lines
                                        .sales_line_count,
                                },
                            )
                        }}
                    </p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.closings.manual_returns') }}
                    </p>
                    <p class="text-lg font-semibold">
                        {{ preview.manual_lines.returns_gross_formatted }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                preview.manual_lines.returns_line_count === 1
                                    ? 'pos::pos.closings.manual_count_one'
                                    : 'pos::pos.closings.manual_count_other',
                                {
                                    count: preview.manual_lines
                                        .returns_line_count,
                                },
                            )
                        }}
                    </p>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.payment_breakdown_title') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{
                                    t(
                                        'pos::pos.closings.columns.payment_method',
                                    )
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_count') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_count')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_gross')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.gross') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.rounding') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.settled') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in preview.payment_breakdown"
                            :key="row.payment_method"
                            class="border-t border-border"
                        >
                            <td class="p-3 font-medium">
                                {{ row.payment_method_label }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_count }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.sales_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_count }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.returns_gross_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.net_gross_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ row.net_rounding_formatted }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ row.net_settled_formatted }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.cash_summary_title') }}
            </h2>
            <div
                class="grid gap-3 rounded-lg border border-border p-4 sm:grid-cols-4"
            >
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.opening_float') }}
                    </div>
                    <div class="font-medium">
                        {{ preview.cash_summary.opening_float_total_formatted }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.cash_sales') }}
                    </div>
                    <div class="font-medium">
                        {{ preview.cash_summary.cash_sales_total_formatted }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.cash_in') }}
                    </div>
                    <div class="font-medium">
                        {{ preview.cash_summary.cash_in_total_formatted }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.cash_out') }}
                    </div>
                    <div class="font-medium">
                        {{ preview.cash_summary.cash_out_total_formatted }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.expected_cash') }}
                    </div>
                    <div class="font-medium">
                        {{ preview.cash_summary.expected_cash_total_formatted }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.counted_cash') }}
                    </div>
                    <div class="font-medium">
                        {{
                            preview.cash_summary.counted_cash_total_formatted ??
                            '–'
                        }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        {{ t('pos::pos.closings.cash_metrics.difference') }}
                    </div>
                    <div class="font-medium">
                        {{
                            preview.cash_summary.difference_total_formatted ??
                            '–'
                        }}
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.register') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.status') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.opening_float')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.expected_cash')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.counted_cash')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.difference') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="session in preview.cash_summary.sessions"
                            :key="session.session_id"
                            class="border-t border-border"
                        >
                            <td class="p-3">{{ session.register_name }}</td>
                            <td class="p-3">{{ session.status }}</td>
                            <td class="p-3 text-right">
                                {{ session.opening_float_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ session.expected_cash_formatted }}
                            </td>
                            <td class="p-3 text-right">
                                {{ session.counted_cash_formatted ?? '–' }}
                            </td>
                            <td class="p-3 text-right">
                                {{ session.difference_formatted ?? '–' }}
                            </td>
                        </tr>
                        <tr v-if="preview.cash_summary.sessions.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('pos::pos.closings.empty_cash') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="canManageClosings" class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.create_title') }}
            </h2>
            <form
                class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-4"
                @submit.prevent="submitClosing"
            >
                <div class="grid gap-2">
                    <Label for="create-closing-date">{{
                        t('pos::pos.closings.close_date')
                    }}</Label>
                    <Input
                        id="create-closing-date"
                        v-model="closeForm.date"
                        type="date"
                        required
                    />
                    <InputError :message="closeForm.errors.date" />
                </div>

                <div class="grid gap-2">
                    <Label for="create-closing-location">{{
                        t('pos::pos.closings.filter_location')
                    }}</Label>
                    <select
                        id="create-closing-location"
                        v-model="closeForm.location_id"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option :value="null">
                            {{ t('pos::pos.closings.all_locations') }}
                        </option>
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }} ({{ location.code }})
                        </option>
                    </select>
                    <InputError :message="closeForm.errors.location_id" />
                </div>

                <div class="grid gap-2">
                    <Label for="create-closing-note">{{
                        t('pos::pos.form.note')
                    }}</Label>
                    <Input
                        id="create-closing-note"
                        v-model="closeForm.note"
                        :placeholder="t('pos::pos.closings.note_placeholder')"
                    />
                    <InputError :message="closeForm.errors.note" />
                </div>

                <div class="flex items-end justify-end">
                    <Button type="submit" :disabled="closeForm.processing">
                        <Spinner v-if="closeForm.processing" />
                        {{ t('pos::pos.closings.create_submit') }}
                    </Button>
                </div>
            </form>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pos::pos.closings.history_title') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.date') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.location') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.sales_count') }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{
                                    t('pos::pos.closings.columns.returns_count')
                                }}
                            </th>
                            <th scope="col" class="p-3 text-right font-medium">
                                {{ t('pos::pos.closings.columns.gross') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.closings.columns.closed_at') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="closing in closings"
                            :key="closing.id"
                            class="border-t border-border"
                        >
                            <td class="p-3 font-medium">
                                <Link
                                    :href="closingShow.url(closing.id)"
                                    class="text-primary underline-offset-4 hover:underline"
                                >
                                    {{ closing.closing_date }}
                                </Link>
                            </td>
                            <td class="p-3">{{ closing.location_name }}</td>
                            <td class="p-3 text-right">
                                {{ closing.sales_count }}
                            </td>
                            <td class="p-3 text-right">
                                {{ closing.returns_count }}
                            </td>
                            <td class="p-3 text-right font-medium">
                                {{ closing.gross_total_formatted }}
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ closing.closed_at_formatted }}
                            </td>
                        </tr>
                        <tr v-if="closings.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('pos::pos.closings.empty_history') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
