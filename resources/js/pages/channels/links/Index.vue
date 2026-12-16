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
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

const props = defineProps<{
    connection: { id: number; name: string };
    links: {
        id: number;
        product_id: number;
        product_sku: string | null;
        product_name: string | null;
        external_id: string | null;
        external_sku: string | null;
        status: string;
        matched_by: string;
    }[];
    total: number;
    page: number;
    per_page: number;
    filters: { status: string; term: string };
    can_manage: boolean;
}>();

const { t } = useI18n();

const base = computed(() => `/app/channels/connections/${props.connection.id}`);
const term = ref(props.filters.term);
const status = ref(props.filters.status);
const statuses = ['publishing', 'linked', 'broken', 'excluded', 'conflict'];
const lastPage = computed(() =>
    Math.max(1, Math.ceil(props.total / props.per_page)),
);

const load = (page: number) =>
    router.get(
        `${base.value}/links`,
        { term: term.value, status: status.value, page },
        { preserveState: true, replace: true },
    );
const remove = (id: number) => router.delete(`${base.value}/links/${id}`);
const exclude = (productId: number) =>
    router.post(`${base.value}/links/exclude`, { product_id: productId });
</script>

<template>
    <Head :title="t('channels::channels.links.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('channels::channels.links.title')"
            :description="t('channels::channels.links.description')"
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button as-child variant="outline">
                <Link :href="base">{{
                    t('channels::channels.links.back')
                }}</Link>
            </Button>
            <Button as-child>
                <Link :href="`${base}/wizard`" data-test="open-wizard">{{
                    t('channels::channels.links.wizard')
                }}</Link>
            </Button>
        </div>

        <PageSection
            as="form"
            class="flex flex-wrap gap-3"
            @submit.prevent="load(1)"
        >
            <Input
                v-model="term"
                class="max-w-xs"
                maxlength="100"
                :placeholder="t('channels::channels.links.search')"
                data-test="links-search"
            />
            <select
                v-model="status"
                class="rounded-md border px-2 text-sm"
                data-test="links-status"
                @change="load(1)"
            >
                <option value="">
                    {{ t('channels::channels.links.all_statuses') }}
                </option>
                <option v-for="item in statuses" :key="item" :value="item">
                    {{ t(`channels::channels.links.status.${item}`) }}
                </option>
            </select>
        </PageSection>

        <p v-if="links.length === 0" class="text-sm" data-test="links-empty">
            {{ t('channels::channels.links.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('channels::channels.links.columns.product') }}
                        </TableHead>
                        <TableHead>
                            {{ t('channels::channels.links.columns.external') }}
                        </TableHead>
                        <TableHead>
                            {{ t('channels::channels.links.columns.status') }}
                        </TableHead>
                        <TableHead>
                            {{
                                t('channels::channels.links.columns.matched_by')
                            }}
                        </TableHead>
                        <TableHead v-if="can_manage"></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="link in links" :key="link.id">
                        <TableCell>
                            {{ link.product_sku }} {{ link.product_name }}
                        </TableCell>
                        <TableCell>
                            {{ link.external_sku ?? link.external_id }}
                        </TableCell>
                        <TableCell>
                            {{
                                t(
                                    `channels::channels.links.status.${link.status}`,
                                )
                            }}
                        </TableCell>
                        <TableCell>
                            {{
                                t(
                                    `channels::channels.links.matched_by.${link.matched_by}`,
                                )
                            }}
                        </TableCell>
                        <TableCell v-if="can_manage" class="flex gap-2">
                            <Button
                                v-if="link.status !== 'excluded'"
                                size="sm"
                                variant="outline"
                                @click="exclude(link.product_id)"
                            >
                                {{ t('channels::channels.links.exclude') }}
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="remove(link.id)"
                            >
                                {{ t('channels::channels.links.remove') }}
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <div class="flex items-center gap-3 text-sm">
            <Button
                size="sm"
                variant="outline"
                :disabled="page <= 1"
                @click="load(page - 1)"
            >
                {{ t('channels::channels.links.previous') }}
            </Button>
            <span>{{ page }} / {{ lastPage }}</span>
            <Button
                size="sm"
                variant="outline"
                :disabled="page >= lastPage"
                @click="load(page + 1)"
            >
                {{ t('channels::channels.links.next') }}
            </Button>
        </div>
    </PageContainer>
</template>
