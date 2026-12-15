<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    cancel as cancelStockTake,
    complete as completeStockTake,
    count as countStockTake,
    index as stockTakesIndex,
} from '@/routes/inventory/stock-takes';
import { destroy as removeStockTakeLine } from '@/routes/inventory/stock-takes/lines';

type StockTakeLine = {
    product_id: number;
    sku: string | null;
    name: string | null;
    expected_quantity: string;
    counted_quantity: string;
    variance: string;
    applied_variance: string | null;
};

type StockTakeDetail = {
    id: number;
    location_id: number;
    location_name: string | null;
    status: string;
    status_label: string;
    note: string | null;
    opened_at: string;
    closed_at: string | null;
    lines: StockTakeLine[];
};

const props = defineProps<{
    stock_take: StockTakeDetail;
    canManage: boolean;
}>();

const { t, formatNumber } = useI18n();

const page = usePage();
const stockTakeError = computed(() => page.props.errors?.stock_take ?? '');
const isOpen = computed(() => props.stock_take.status === 'open');

const form = useForm({
    product_sku: '',
    counted_quantity: '',
});

const submitCount = (): void => {
    form.post(countStockTake.url(props.stock_take.id), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
    });
};

const complete = (): void => {
    if (
        !window.confirm(t('inventory::inventory.stock_takes.complete_confirm'))
    ) {
        return;
    }

    router.post(
        completeStockTake.url(props.stock_take.id),
        {},
        { preserveScroll: true },
    );
};

const cancel = (): void => {
    if (!window.confirm(t('inventory::inventory.stock_takes.cancel_confirm'))) {
        return;
    }

    router.post(cancelStockTake.url(props.stock_take.id));
};

const removeLine = (line: StockTakeLine): void => {
    if (
        !window.confirm(
            t('inventory::inventory.stock_takes.remove_line_confirm'),
        )
    ) {
        return;
    }

    router.delete(
        removeStockTakeLine.url({
            stockTake: props.stock_take.id,
            product: line.product_id,
        }),
        { preserveScroll: true },
    );
};

const format = (value: string): string =>
    formatNumber(value, { maximumFractionDigits: 3 });
</script>

<template>
    <Head :title="t('inventory::inventory.stock_takes.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="`${t('inventory::inventory.stock_takes.detail_title')} #${stock_take.id}`"
            :description="`${stock_take.location_name ?? ''} — ${stock_take.status_label}`"
        />

        <div class="flex gap-2">
            <Button variant="outline" size="sm" as-child>
                <Link :href="stockTakesIndex.url()">
                    {{ t('inventory::inventory.stock_takes.back') }}
                </Link>
            </Button>
        </div>

        <InputError :message="stockTakeError" />

        <form
            v-if="canManage && isOpen"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
            @submit.prevent="submitCount"
        >
            <h2 class="text-sm font-medium sm:col-span-2">
                {{ t('inventory::inventory.stock_takes.count_form.title') }}
            </h2>
            <div class="grid gap-2">
                <Label for="count-sku">{{
                    t('inventory::inventory.stock.form.product_sku')
                }}</Label>
                <Input id="count-sku" v-model="form.product_sku" required />
                <InputError :message="form.errors.product_sku" />
            </div>
            <div class="grid gap-2">
                <Label for="count-quantity">{{
                    t('inventory::inventory.stock_takes.count_form.counted')
                }}</Label>
                <Input
                    id="count-quantity"
                    v-model="form.counted_quantity"
                    inputmode="decimal"
                    required
                />
                <InputError :message="form.errors.counted_quantity" />
            </div>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{
                        t('inventory::inventory.stock_takes.count_form.submit')
                    }}
                </Button>
                <Button type="button" variant="secondary" @click="complete">
                    {{ t('inventory::inventory.stock_takes.complete') }}
                </Button>
                <Button type="button" variant="outline" @click="cancel">
                    {{ t('inventory::inventory.stock_takes.cancel') }}
                </Button>
            </div>
        </form>

        <div class="overflow-x-auto rounded-lg border border-border">
            <table class="w-full border-collapse text-sm">
                <thead class="bg-muted/40 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">
                            {{ t('inventory::inventory.stock.table.product') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('inventory::inventory.stock.table.sku') }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.expected',
                                )
                            }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.counted',
                                )
                            }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.variance',
                                )
                            }}
                        </th>
                        <th class="p-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in stock_take.lines"
                        :key="line.product_id"
                        class="border-t border-border"
                    >
                        <td class="p-3">
                            {{ line.name ?? `#${line.product_id}` }}
                        </td>
                        <td class="p-3 text-muted-foreground">
                            {{ line.sku ?? '-' }}
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ format(line.expected_quantity) }}
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ format(line.counted_quantity) }}
                        </td>
                        <td
                            class="p-3 text-right tabular-nums"
                            :class="
                                Number(line.variance) < 0
                                    ? 'text-amber-600'
                                    : Number(line.variance) > 0
                                      ? 'text-emerald-600'
                                      : ''
                            "
                        >
                            {{ format(line.variance) }}
                        </td>
                        <td class="p-3 text-right">
                            <Button
                                v-if="canManage && isOpen"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="removeLine(line)"
                            >
                                {{
                                    t(
                                        'inventory::inventory.stock_takes.remove_line',
                                    )
                                }}
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="stock_take.lines.length === 0">
                        <td
                            colspan="6"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('inventory::inventory.stock_takes.no_lines') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
