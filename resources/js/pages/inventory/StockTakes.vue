<script setup lang="ts">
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

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('inventory::inventory.stock_takes.title')"
            :description="t('inventory::inventory.stock_takes.description')"
        />

        <form
            v-if="canManage"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
            @submit.prevent="submit"
        >
            <h2 class="text-sm font-medium sm:col-span-2">
                {{ t('inventory::inventory.stock_takes.form.title') }}
            </h2>
            <div class="grid gap-2">
                <Label for="stock-take-location">{{
                    t('inventory::inventory.stock.location')
                }}</Label>
                <select
                    id="stock-take-location"
                    v-model="form.location_id"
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
        </form>

        <div class="overflow-x-auto rounded-lg border border-border">
            <table class="w-full border-collapse text-sm">
                <thead class="bg-muted/40 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">
                            {{ t('inventory::inventory.transfers.table.date') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('inventory::inventory.stock.location') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{
                                t(
                                    'inventory::inventory.stock_takes.table.status',
                                )
                            }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{
                                t('inventory::inventory.transfers.table.lines')
                            }}
                        </th>
                        <th class="p-3 text-right font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="take in stock_takes"
                        :key="take.id"
                        class="border-t border-border"
                    >
                        <td class="p-3">
                            {{ formatDateTime(take.opened_at) }}
                        </td>
                        <td class="p-3">
                            {{ take.location_name ?? `#${take.location_id}` }}
                        </td>
                        <td class="p-3">{{ take.status_label }}</td>
                        <td class="p-3 text-right tabular-nums">
                            {{ take.line_count }}
                        </td>
                        <td class="p-3 text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="showStockTake.url(take.id)">
                                    {{
                                        t(
                                            'inventory::inventory.stock_takes.open',
                                        )
                                    }}
                                </Link>
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="stock_takes.length === 0">
                        <td
                            colspan="5"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('inventory::inventory.stock_takes.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
