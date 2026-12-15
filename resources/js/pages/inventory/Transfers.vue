<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { store as storeTransfer } from '@/routes/inventory/transfers';

type LocationOption = {
    id: number;
    name: string;
    active: boolean;
};

type TransferLine = {
    product_id: number;
    sku: string | null;
    name: string | null;
    quantity: string;
};

type TransferItem = {
    id: number;
    from_location_id: number;
    to_location_id: number;
    note: string | null;
    occurred_at: string;
    lines: TransferLine[];
};

const props = defineProps<{
    locations: LocationOption[];
    transfers: TransferItem[];
    canManage: boolean;
}>();

const { t, formatNumber, formatDateTime } = useI18n();

const activeLocations = computed(() =>
    props.locations.filter((location) => location.active),
);

const newOperationKey = (): string =>
    `ui-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;

const form = useForm({
    from_location_id: null as number | null,
    to_location_id: null as number | null,
    note: '',
    lines: [{ product_sku: '', quantity: '' }],
    operation_key: newOperationKey(),
});

const locationName = (id: number): string =>
    props.locations.find((location) => location.id === id)?.name ?? `#${id}`;

const addLine = (): void => {
    form.lines.push({ product_sku: '', quantity: '' });
};

const removeLine = (index: number): void => {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
};

const submit = (): void => {
    form.post(storeTransfer.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('note', 'lines');
            form.operation_key = newOperationKey();
        },
    });
};

const lineError = (index: number, field: string): string | undefined =>
    (form.errors as Record<string, string | undefined>)[
        `lines.${index}.${field}`
    ];
</script>

<template>
    <Head :title="t('inventory::inventory.transfers.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('inventory::inventory.transfers.title')"
            :description="t('inventory::inventory.transfers.description')"
        />

        <div
            v-if="activeLocations.length < 2"
            class="rounded-lg border border-dashed border-border p-6 text-sm text-muted-foreground"
        >
            {{ t('inventory::inventory.transfers.need_two_locations') }}
        </div>

        <form
            v-else-if="canManage"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
            @submit.prevent="submit"
        >
            <h2 class="text-sm font-medium sm:col-span-2">
                {{ t('inventory::inventory.transfers.form.title') }}
            </h2>

            <div class="grid gap-2">
                <Label for="transfer-from">{{
                    t('inventory::inventory.transfers.form.from')
                }}</Label>
                <select
                    id="transfer-from"
                    v-model="form.from_location_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    required
                >
                    <option :value="null">
                        {{ t('inventory::inventory.transfers.form.select') }}
                    </option>
                    <option
                        v-for="location in activeLocations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }}
                    </option>
                </select>
                <InputError :message="form.errors.from_location_id" />
            </div>

            <div class="grid gap-2">
                <Label for="transfer-to">{{
                    t('inventory::inventory.transfers.form.to')
                }}</Label>
                <select
                    id="transfer-to"
                    v-model="form.to_location_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    required
                >
                    <option :value="null">
                        {{ t('inventory::inventory.transfers.form.select') }}
                    </option>
                    <option
                        v-for="location in activeLocations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }}
                    </option>
                </select>
                <InputError :message="form.errors.to_location_id" />
            </div>

            <div
                v-for="(line, index) in form.lines"
                :key="index"
                class="grid gap-2 sm:col-span-2 sm:grid-cols-[2fr_1fr_auto]"
            >
                <div class="grid gap-1">
                    <Label :for="`transfer-sku-${index}`">{{
                        t('inventory::inventory.transfers.form.line_sku')
                    }}</Label>
                    <Input
                        :id="`transfer-sku-${index}`"
                        v-model="line.product_sku"
                        required
                    />
                    <InputError :message="lineError(index, 'product_sku')" />
                </div>
                <div class="grid gap-1">
                    <Label :for="`transfer-quantity-${index}`">{{
                        t('inventory::inventory.transfers.form.line_quantity')
                    }}</Label>
                    <Input
                        :id="`transfer-quantity-${index}`"
                        v-model="line.quantity"
                        inputmode="decimal"
                        required
                    />
                    <InputError :message="lineError(index, 'quantity')" />
                </div>
                <div class="flex items-end">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="form.lines.length === 1"
                        @click="removeLine(index)"
                    >
                        {{
                            t('inventory::inventory.transfers.form.remove_line')
                        }}
                    </Button>
                </div>
            </div>
            <InputError class="sm:col-span-2" :message="form.errors.lines" />
            <InputError
                class="sm:col-span-2"
                :message="form.errors.operation_key"
            />

            <div class="grid gap-2 sm:col-span-2">
                <Label for="transfer-note">{{
                    t('inventory::inventory.transfers.form.note')
                }}</Label>
                <Input id="transfer-note" v-model="form.note" />
                <InputError :message="form.errors.note" />
            </div>

            <div class="flex gap-2 sm:col-span-2">
                <Button type="button" variant="outline" @click="addLine">
                    {{ t('inventory::inventory.transfers.form.add_line') }}
                </Button>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('inventory::inventory.transfers.form.submit') }}
                </Button>
            </div>
        </form>

        <div class="flex flex-col gap-2">
            <h2 class="text-sm font-medium">
                {{ t('inventory::inventory.transfers.recent') }}
            </h2>
            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'inventory::inventory.transfers.table.date',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'inventory::inventory.transfers.table.route',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'inventory::inventory.transfers.table.lines',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="transfer in transfers"
                            :key="transfer.id"
                            class="align-top"
                        >
                            <TableCell>
                                {{ formatDateTime(transfer.occurred_at) }}
                            </TableCell>
                            <TableCell>
                                {{ locationName(transfer.from_location_id) }} →
                                {{ locationName(transfer.to_location_id) }}
                            </TableCell>
                            <TableCell>
                                <div
                                    v-for="line in transfer.lines"
                                    :key="line.product_id"
                                >
                                    {{
                                        line.name ??
                                        line.sku ??
                                        `#${line.product_id}`
                                    }}
                                    ×
                                    {{
                                        formatNumber(line.quantity, {
                                            maximumFractionDigits: 3,
                                        })
                                    }}
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="transfers.length === 0">
                            <TableCell
                                colspan="3"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('inventory::inventory.transfers.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </div>
</template>
