<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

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

const { t } = useI18n();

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

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
        <div class="flex items-start justify-between gap-4">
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

        <table v-else class="w-full text-sm" data-test="shortage-table">
            <thead>
                <tr class="border-b text-left">
                    <th class="py-2">
                        {{ t('manufacturing::shortages.product') }}
                    </th>
                    <th>{{ t('manufacturing::shortages.location') }}</th>
                    <th>{{ t('manufacturing::shortages.required') }}</th>
                    <th>{{ t('manufacturing::shortages.free') }}</th>
                    <th>{{ t('manufacturing::shortages.shortage') }}</th>
                    <th>{{ t('manufacturing::shortages.needed_by') }}</th>
                    <th>{{ t('manufacturing::shortages.orders') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="line in lines"
                    :key="`${line.location.id}-${line.product.sku}`"
                    class="border-b"
                >
                    <td class="py-2">
                        {{ line.product.sku }} · {{ line.product.name }}
                    </td>
                    <td>{{ line.location.name }}</td>
                    <td>{{ line.required_quantity }}</td>
                    <td>{{ line.free_quantity }}</td>
                    <td>{{ line.shortage_quantity }}</td>
                    <td>{{ line.needed_by ?? '' }}</td>
                    <td>
                        <Link
                            v-for="id in line.order_ids"
                            :key="id"
                            :href="`/app/manufacturing/orders/${id}`"
                            class="mr-1 underline"
                            >#{{ id }}</Link
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
