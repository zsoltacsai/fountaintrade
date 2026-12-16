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
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    show as showStockTake,
    store as storeStockTake,
} from '@/routes/inventory/stock-takes';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type LocationOption = {
    id: number;
    name: string;
    active: boolean;
};

type StockTakeItem = {
    id: number;
    location_id: number;
    location_name: string | null;
    status: string;
    status_label: string;
    note: string | null;
    opened_at: string;
    closed_at: string | null;
    line_count: number;
};

const props = defineProps<{
    locations: LocationOption[];
    stock_takes: StockTakeItem[];
    canManage: boolean;
}>();

const { t, formatDateTime } = useI18n();

const activeLocations = computed(() =>
    props.locations.filter((location) => location.active),
);

const form = useForm({
    location_id: null as number | null,
    note: '',
});

const submit = (): void => {
    form.post(storeStockTake.url(), { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('inventory::inventory.stock_takes.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('inventory::inventory.stock_takes.title')"
            :description="t('inventory::inventory.stock_takes.description')"
        />

        <PageSection
            as="form"
            v-if="canManage"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submit"
        >
            <h2 class="text-sm font-medium sm:col-span-2">
                {{ t('inventory::inventory.stock_takes.form.title') }}
            </h2>
            <div class="grid gap-2">
                <Label for="stock-take-location">{{
                    t('inventory::inventory.stock.location')
                }}</Label>
                <NativeSelect
                    id="stock-take-location"
                    v-model="form.location_id"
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
                </NativeSelect>
                <InputError :message="form.errors.location_id" />
            </div>
            <div class="grid gap-2">
                <Label for="stock-take-note">{{
                    t('inventory::inventory.transfers.form.note')
                }}</Label>
                <Input id="stock-take-note" v-model="form.note" />
                <InputError :message="form.errors.note" />
            </div>
            <div class="sm:col-span-2">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('inventory::inventory.stock_takes.form.submit') }}
                </Button>
            </div>
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.transfers.table.date') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.stock.location') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.status',
                                )
                            }}
                        </TableHead>
                        <TableHead class="text-right font-medium">
                            {{
                                t('inventory::inventory.transfers.table.lines')
                            }}
                        </TableHead>
                        <TableHead class="text-right font-medium"></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="take in stock_takes" :key="take.id">
                        <TableCell>
                            {{ formatDateTime(take.opened_at) }}
                        </TableCell>
                        <TableCell>
                            {{ take.location_name ?? `#${take.location_id}` }}
                        </TableCell>
                        <TableCell>{{ take.status_label }}</TableCell>
                        <TableCell class="text-right tabular-nums">
                            {{ take.line_count }}
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="showStockTake.url(take.id)">
                                    {{
                                        t(
                                            'inventory::inventory.stock_takes.open',
                                        )
                                    }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="stock_takes.length === 0">
                        <TableCell
                            colspan="5"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('inventory::inventory.stock_takes.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
