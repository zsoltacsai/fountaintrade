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
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type ShortageRow = {
    product: { sku: string | null; name: string | null; unit: string | null };
    location: { id: number; name: string | null };
    required_quantity: string;
    free_quantity: string;
    shortage_quantity: string;
    needed_by: string | null;
    order_ids: number[];
};

const props = defineProps<{
    lines: ShortageRow[];
    expand: boolean;
}>();

const { t, formatQuantity } = useI18n();

const toggle = (): void => {
    router.get(
        '/app/manufacturing/shortages',
        { expand: props.expand ? undefined : 1 },
        { preserveState: true },
    );
};
</script>

<template>
    <Head :title="t('manufacturing::shortages.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="t('manufacturing::shortages.title')"
                :description="t('manufacturing::shortages.description')"
            />
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    data-test="shortage-expand"
                    @click="toggle"
                >
                    {{
                        expand
                            ? t('manufacturing::shortages.semi_level')
                            : t('manufacturing::shortages.raw_level')
                    }}
                </Button>
                <Button variant="outline" as-child>
                    <a
                        :href="`/app/manufacturing/shortages/export${expand ? '?expand=1' : ''}`"
                        >{{ t('manufacturing::shortages.export') }}</a
                    >
                </Button>
            </div>
        </div>

        <p v-if="lines.length === 0" class="text-sm text-muted-foreground">
            {{ t('manufacturing::shortages.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table data-test="shortage-table">
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('manufacturing::shortages.product') }}
                        </TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.location')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.required')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.free')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.shortage')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.needed_by')
                        }}</TableHead>
                        <TableHead>{{
                            t('manufacturing::shortages.orders')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="line in lines"
                        :key="`${line.location.id}-${line.product.sku}`"
                    >
                        <TableCell>
                            {{ line.product.sku }} · {{ line.product.name }}
                        </TableCell>
                        <TableCell>{{ line.location.name }}</TableCell>
                        <TableCell>{{
                            formatQuantity(line.required_quantity)
                        }}</TableCell>
                        <TableCell>{{
                            formatQuantity(line.free_quantity)
                        }}</TableCell>
                        <TableCell>{{
                            formatQuantity(line.shortage_quantity)
                        }}</TableCell>
                        <TableCell>{{ line.needed_by ?? '' }}</TableCell>
                        <TableCell>
                            <Link
                                v-for="id in line.order_ids"
                                :key="id"
                                :href="`/app/manufacturing/orders/${id}`"
                                class="mr-1 underline"
                                >#{{ id }}</Link
                            >
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
