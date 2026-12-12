<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';

type BomSummary = {
    id: number;
    product: { sku: string | null; name: string | null };
    version: number;
    status: string;
    status_label: string;
    output_quantity: string;
    valid_from: string | null;
    valid_to: string | null;
    lines_count: number;
    has_archived_component: boolean;
};

const props = defineProps<{
    boms: BomSummary[];
    filters: { status: string | null; q: string };
    statuses: { value: string; label: string }[];
    pagination: { current_page: number; last_page: number; total: number };
    can_manage: boolean;
}>();

const { t } = useI18n();
const term = ref(props.filters.q);
const status = ref(props.filters.status ?? '');
const usedSku = ref('');
const used = ref<BomSummary[] | null>(null);

const search = (page = 1): void => {
    router.get(
        '/app/manufacturing/boms',
        { q: term.value || undefined, status: status.value || undefined, page },
        { preserveState: true, preserveScroll: true },
    );
};

const whereUsed = async (): Promise<void> => {
    const response = await fetch(
        `/app/manufacturing/boms/where-used?sku=${encodeURIComponent(usedSku.value)}`,
        { headers: { Accept: 'application/json' } },
    );

    used.value = ((await response.json()) as { boms: BomSummary[] }).boms;
};
</script>

<template>
    <Head :title="t('manufacturing::boms.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
        <div class="flex items-start justify-between gap-4">
            <Heading
                :title="t('manufacturing::boms.title')"
                :description="t('manufacturing::boms.description')"
            />
            <Button v-if="can_manage" as-child>
                <Link href="/app/manufacturing/boms/create">{{
                    t('manufacturing::boms.list.new')
                }}</Link>
            </Button>
        </div>

        <form class="flex gap-2" @submit.prevent="search()">
            <Input
                v-model="term"
                data-test="bom-search"
                :placeholder="t('manufacturing::boms.list.search')"
            />
            <select
                v-model="status"
                data-test="bom-status"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                @change="search()"
            >
                <option value="">
                    {{ t('manufacturing::boms.list.all_statuses') }}
                </option>
                <option
                    v-for="item in statuses"
                    :key="item.value"
                    :value="item.value"
                >
                    {{ item.label }}
                </option>
            </select>
        </form>

        <p v-if="boms.length === 0" class="text-sm text-muted-foreground">
            {{ t('manufacturing::boms.list.empty') }}
        </p>

        <table v-else class="w-full text-sm" data-test="bom-table">
            <thead>
                <tr class="border-b text-left">
                    <th class="py-2">SKU</th>
                    <th>{{ t('manufacturing::boms.edit.name') }}</th>
                    <th>{{ t('manufacturing::boms.list.version') }}</th>
                    <th>{{ t('manufacturing::boms.list.lines') }}</th>
                    <th>{{ t('manufacturing::boms.list.valid') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="bom in boms" :key="bom.id" class="border-b">
                    <td class="py-2">
                        <Link
                            :href="`/app/manufacturing/boms/${bom.id}`"
                            class="underline"
                            >{{ bom.product.sku }}</Link
                        >
                    </td>
                    <td>{{ bom.product.name }}</td>
                    <td>v{{ bom.version }} · {{ bom.status_label }}</td>
                    <td>{{ bom.lines_count }}</td>
                    <td>
                        {{ bom.valid_from ?? '' }}
                        {{ bom.valid_to ? '– ' + bom.valid_to : '' }}
                    </td>
                    <td class="text-amber-600">
                        {{
                            bom.has_archived_component
                                ? t('manufacturing::boms.list.archived_warning')
                                : ''
                        }}
                    </td>
                </tr>
            </tbody>
        </table>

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

        <section class="flex flex-col gap-2">
            <h2 class="text-sm font-medium">
                {{ t('manufacturing::boms.list.where_used') }}
            </h2>
            <form class="flex gap-2" @submit.prevent="whereUsed">
                <Input
                    v-model="usedSku"
                    data-test="where-used-sku"
                    :placeholder="
                        t('manufacturing::boms.list.where_used_placeholder')
                    "
                />
                <Button type="submit" variant="outline">OK</Button>
            </form>
            <p
                v-if="used !== null && used.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('manufacturing::boms.list.where_used_empty') }}
            </p>
            <ul
                v-else-if="used !== null"
                class="text-sm"
                data-test="where-used"
            >
                <li v-for="bom in used" :key="bom.id">
                    <Link
                        :href="`/app/manufacturing/boms/${bom.id}`"
                        class="underline"
                        >{{ bom.product.sku }} v{{ bom.version }}</Link
                    >
                    · {{ bom.status_label }}
                </li>
            </ul>
        </section>
    </div>
</template>
