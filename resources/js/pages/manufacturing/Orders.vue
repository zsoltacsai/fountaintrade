<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type OrderSummary = {
    id: number;
    label: string;
    status: string;
    status_label: string;
    product: { sku: string | null; name: string | null };
    planned_quantity: string;
    completed_quantity: string;
    due_on: string | null;
};

const props = defineProps<{
    orders: OrderSummary[];
    filters: { status: string | null };
    statuses: { value: string; label: string }[];
    pagination: { current_page: number; last_page: number; total: number };
    can_manage: boolean;
}>();

const { t, formatQuantity } = useI18n();
const status = ref(props.filters.status ?? '');

const search = (page = 1): void => {
    router.get(
        '/app/manufacturing/orders',
        { status: status.value || undefined, page },
        { preserveState: true, preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="t('manufacturing::orders.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="t('manufacturing::orders.title')"
                :description="t('manufacturing::orders.description')"
            />
            <div v-if="can_manage" class="flex gap-2">
                <Button variant="outline" as-child>
                    <Link href="/app/manufacturing/orders/assemble">{{
                        t('manufacturing::orders.edit.assemble')
                    }}</Link>
                </Button>
                <Button as-child>
                    <Link href="/app/manufacturing/orders/create">{{
                        t('manufacturing::orders.list.new')
                    }}</Link>
                </Button>
            </div>
        </div>

        <select
            v-model="status"
            data-test="order-status"
            class="h-9 w-fit rounded-md border border-input bg-background px-3 text-sm"
            @change="search()"
        >
            <option value="">
                {{ t('manufacturing::orders.list.all_statuses') }}
            </option>
            <option
                v-for="item in statuses"
                :key="item.value"
                :value="item.value"
            >
                {{ item.label }}
            </option>
        </select>

        <p v-if="orders.length === 0" class="text-sm text-muted-foreground">
            {{ t('manufacturing::orders.list.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table data-test="order-table">
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('manufacturing::orders.list.number') }}
                        </TableHead>
                        <TableHead>{{
                            t('manufacturing::orders.list.product')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::orders.list.planned')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::orders.list.completed')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::orders.list.due')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::orders.list.status')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="order in orders" :key="order.id">
                        <TableCell>
                            <Link
                                :href="`/app/manufacturing/orders/${order.id}`"
                                class="underline"
                                >{{ order.label }}</Link
                            >
                        </TableCell>
                        <TableCell
                            >{{ order.product.sku }} ·
                            {{ order.product.name }}</TableCell
                        >
                        <TableCell>{{
                            formatQuantity(order.planned_quantity)
                        }}</TableCell>
                        <TableCell>{{
                            formatQuantity(order.completed_quantity)
                        }}</TableCell>
                        <TableCell>{{ order.due_on ?? '' }}</TableCell>
                        <TableCell>{{ order.status_label }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <div v-if="pagination.last_page > 1" class="flex gap-2 text-sm">
            <Button
                variant="outline"
                :disabled="pagination.current_page <= 1"
                @click="search(pagination.current_page - 1)"
                >‹</Button
            >
            <span class="self-center"
                >{{ pagination.current_page }} /
                {{ pagination.last_page }}</span
            >
            <Button
                variant="outline"
                :disabled="pagination.current_page >= pagination.last_page"
                @click="search(pagination.current_page + 1)"
                >›</Button
            >
        </div>
    </PageContainer>
</template>
