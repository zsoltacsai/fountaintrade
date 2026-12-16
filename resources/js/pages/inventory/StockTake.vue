<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    cancel as cancelStockTake,
    complete as completeStockTake,
    count as countStockTake,
    index as stockTakesIndex,
} from '@/routes/inventory/stock-takes';
import { destroy as removeStockTakeLine } from '@/routes/inventory/stock-takes/lines';
import PageSection from '@/components/PageSection.vue';
import FormField from '@/components/FormField.vue';
import FormGrid from '@/components/FormGrid.vue';
import PageContainer from '@/components/PageContainer.vue';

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

const { t, formatQuantity } = useI18n();

const page = usePage();
const stockTakeError = computed(() => page.props.errors?.stock_take ?? '');
const isOpen = computed(() => props.stock_take.status === 'open');

const form = useForm({
    product_sku: '',
    counted_quantity: '',
});

const focusField = (name: 'code' | 'quantity'): void => {
    void nextTick(() => {
        const field = document.querySelector<HTMLInputElement>(
            `[data-count="${name}"]`,
        );

        field?.focus();
        field?.select();
    });
};

const submitCount = (): void => {
    form.post(countStockTake.url(props.stock_take.id), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            focusField('code');
        },
    });
};

const confirmCode = (): void => {
    if (form.product_sku.trim() !== '') {
        focusField('quantity');
    }
};

const editLine = (line: StockTakeLine): void => {
    form.clearErrors();
    form.product_sku = line.sku ?? '';
    form.counted_quantity = String(Number(line.counted_quantity));
    focusField('quantity');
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
</script>

<template>
    <Head :title="t('inventory::inventory.stock_takes.title')" />

    <PageContainer width="5xl">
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

        <PageSection
            as="form"
            v-if="canManage && isOpen"
            :title="t('inventory::inventory.stock_takes.count_form.title')"
            @submit.prevent="submitCount"
        >
            <FormGrid :columns="2">
                <FormField
                    :label="
                        t('inventory::inventory.stock_takes.count_form.code')
                    "
                    :hint="
                        t(
                            'inventory::inventory.stock_takes.count_form.code_hint',
                        )
                    "
                    :error="form.errors.product_sku"
                    required
                >
                    <template #default="{ id, describedBy, invalid }">
                        <Input
                            :id="id"
                            v-model="form.product_sku"
                            data-count="code"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            autocomplete="off"
                            autofocus
                            required
                            @keydown.enter.prevent="confirmCode"
                        />
                    </template>
                </FormField>
                <FormField
                    :label="
                        t('inventory::inventory.stock_takes.count_form.counted')
                    "
                    :hint="
                        t(
                            'inventory::inventory.stock_takes.count_form.counted_hint',
                        )
                    "
                    :error="form.errors.counted_quantity"
                    required
                >
                    <template #default="{ id, describedBy, invalid }">
                        <Input
                            :id="id"
                            v-model="form.counted_quantity"
                            data-count="quantity"
                            inputmode="decimal"
                            autocomplete="off"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            required
                        />
                    </template>
                </FormField>
            </FormGrid>
            <div class="flex flex-wrap gap-2">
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
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.stock.table.product') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.stock.table.sku') }}
                        </TableHead>
                        <TableHead class="text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.expected',
                                )
                            }}
                        </TableHead>
                        <TableHead class="text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.counted',
                                )
                            }}
                        </TableHead>
                        <TableHead class="text-right font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.variance',
                                )
                            }}
                        </TableHead>
                        <TableHead></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="line in stock_take.lines"
                        :key="line.product_id"
                    >
                        <TableCell>
                            {{ line.name ?? `#${line.product_id}` }}
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ line.sku ?? '-' }}
                        </TableCell>
                        <TableCell class="text-right tabular-nums">
                            {{ formatQuantity(line.expected_quantity) }}
                        </TableCell>
                        <TableCell class="text-right tabular-nums">
                            {{ formatQuantity(line.counted_quantity) }}
                        </TableCell>
                        <TableCell
                            class="text-right tabular-nums"
                            :class="
                                Number(line.variance) < 0
                                    ? 'text-amber-600'
                                    : Number(line.variance) > 0
                                      ? 'text-emerald-600'
                                      : ''
                            "
                        >
                            {{ formatQuantity(line.variance) }}
                        </TableCell>
                        <TableCell class="text-right">
                            <div
                                v-if="canManage && isOpen"
                                class="flex flex-wrap justify-end gap-2"
                            >
                                <Button
                                    v-if="line.sku"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="editLine(line)"
                                >
                                    {{
                                        t(
                                            'inventory::inventory.stock_takes.count_form.edit_line',
                                        )
                                    }}
                                </Button>
                                <Button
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
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="stock_take.lines.length === 0">
                        <TableCell
                            colspan="6"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('inventory::inventory.stock_takes.no_lines') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
