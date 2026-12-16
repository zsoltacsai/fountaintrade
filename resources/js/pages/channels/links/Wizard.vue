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
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Product = { id: number; sku: string; name: string };

const props = defineProps<{
    connection: { id: number; name: string };
    run: {
        id: number;
        status: string;
        items_total: number;
        summary: Record<string, number>;
        error_code: string | null;
    } | null;
    bucket: string;
    candidates: {
        id: number;
        external_id: string;
        external_sku: string | null;
        name: string;
        decision: string;
        matched_product_id: number | null;
        matched_product_sku: string | null;
        matched_product_name: string | null;
        matched_by: string | null;
        reason: string | null;
    }[];
    total: number;
    page: number;
    per_page: number;
    can_manage: boolean;
}>();

const { t } = useI18n();

const base = computed(() => `/app/channels/connections/${props.connection.id}`);
const buckets = ['matched', 'shop_only', 'ambiguous'];
const selected = ref<number[]>([]);
const terms = reactive<Record<number, string>>({});
const found = reactive<Record<number, Product[]>>({});
const lastPage = computed(() =>
    Math.max(1, Math.ceil(props.total / props.per_page)),
);
const running = computed(() => props.run?.status === 'running');
const ready = computed(() => props.run?.status === 'ready');
let timer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    timer = setInterval(() => {
        if (running.value) {
            router.reload({ only: ['run'] });
        }
    }, 3000);
});
onBeforeUnmount(() => {
    if (timer !== null) {
        clearInterval(timer);
    }
});

const open = (bucket: string, page = 1) =>
    router.get(
        `${base.value}/wizard`,
        { bucket, page },
        { preserveState: true, replace: true },
    );
const post = (path: string, data: Record<string, unknown> = {}) =>
    router.post(`${base.value}/wizard/${path}`, data as never);
const approve = (ids: number[] | null) =>
    post(
        `${props.run?.id}/approve`,
        ids === null ? {} : { candidate_ids: ids },
    );
const search = async (candidateId: number) => {
    const term = (terms[candidateId] ?? '').trim();

    if (term === '') {
        return;
    }

    const response = await fetch(
        `${base.value}/links/products?term=${encodeURIComponent(term)}`,
        { headers: { Accept: 'application/json' } },
    );

    if (response.ok) {
        found[candidateId] = (
            (await response.json()) as { products: Product[] }
        ).products;
    }
};
const link = (candidateId: number, productId: number) =>
    post(`${props.run?.id}/candidates/${candidateId}/link`, {
        product_id: productId,
    });
</script>

<template>
    <Head :title="t('channels::channels.wizard.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('channels::channels.wizard.title')"
            :description="t('channels::channels.wizard.description')"
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button as-child variant="outline">
                <Link :href="`${base}/links`">{{
                    t('channels::channels.links.title')
                }}</Link>
            </Button>
            <Button
                v-if="can_manage && !running"
                data-test="wizard-start"
                @click="post('start')"
            >
                {{
                    run === null
                        ? t('channels::channels.wizard.start')
                        : t('channels::channels.wizard.restart')
                }}
            </Button>
            <Button
                v-if="can_manage && running && run"
                variant="outline"
                @click="post(`${run.id}/resume`)"
            >
                {{ t('channels::channels.wizard.resume') }}
            </Button>
            <Button
                v-if="can_manage && (running || ready) && run"
                variant="outline"
                @click="post(`${run.id}/cancel`)"
            >
                {{ t('channels::channels.wizard.cancel') }}
            </Button>
            <Button
                v-if="can_manage && ready && run"
                variant="outline"
                data-test="wizard-close"
                @click="post(`${run.id}/close`)"
            >
                {{ t('channels::channels.wizard.close') }}
            </Button>
        </div>

        <p v-if="run === null" class="text-sm" data-test="wizard-empty">
            {{ t('channels::channels.wizard.no_run') }}
        </p>
        <p v-else-if="running" class="text-sm" data-test="wizard-running">
            {{
                t('channels::channels.wizard.running', {
                    count: String(run.items_total),
                })
            }}
        </p>
        <p v-else-if="run.status === 'failed'" class="text-sm">
            {{ t('channels::channels.wizard.failed') }}
            <span v-if="run.error_code">{{
                t(`channels::channels.wizard.error.${run.error_code}`)
            }}</span>
        </p>
        <p v-else-if="run.status === 'cancelled'" class="text-sm">
            {{ t('channels::channels.wizard.cancelled') }}
        </p>
        <p v-else-if="run.status === 'closed'" class="text-sm">
            {{ t('channels::channels.wizard.closed') }}
        </p>

        <template v-if="ready && run">
            <p class="text-sm">{{ t('channels::channels.wizard.ready') }}</p>
            <dl class="flex flex-wrap gap-6 text-sm" data-test="wizard-summary">
                <div
                    v-for="key in [...buckets, 'vendolum_only']"
                    :key="key"
                    class="flex gap-2"
                >
                    <dt>{{ t(`channels::channels.wizard.summary.${key}`) }}</dt>
                    <dd>{{ run.summary[key] ?? 0 }}</dd>
                </div>
            </dl>

            <div class="flex gap-2">
                <Button
                    v-for="item in buckets"
                    :key="item"
                    size="sm"
                    :variant="item === bucket ? 'default' : 'outline'"
                    @click="open(item)"
                >
                    {{ t(`channels::channels.wizard.bucket.${item}`) }}
                </Button>
            </div>

            <div v-if="can_manage && bucket === 'matched'" class="flex gap-3">
                <Button data-test="approve-all" @click="approve(null)">
                    {{ t('channels::channels.wizard.approve_all') }}
                </Button>
                <Button
                    variant="outline"
                    :disabled="selected.length === 0"
                    @click="approve(selected)"
                >
                    {{ t('channels::channels.wizard.approve_selected') }}
                </Button>
            </div>

            <p v-if="candidates.length === 0" class="text-sm">
                {{ t('channels::channels.wizard.empty') }}
            </p>
            <PageSection as="div" flush v-else>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead v-if="bucket === 'matched'"></TableHead>
                            <TableHead>
                                {{
                                    t('channels::channels.wizard.columns.shop')
                                }}
                            </TableHead>
                            <TableHead>
                                {{ t('channels::channels.wizard.columns.sku') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t(
                                        'channels::channels.wizard.columns.product',
                                    )
                                }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t(
                                        'channels::channels.wizard.columns.decision',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="candidate in candidates"
                            :key="candidate.id"
                            class="align-top"
                        >
                            <TableCell v-if="bucket === 'matched'">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    :value="candidate.id"
                                    :disabled="candidate.decision !== 'pending'"
                                />
                            </TableCell>
                            <TableCell>{{ candidate.name }}</TableCell>
                            <TableCell>
                                {{ candidate.external_sku }}
                                <span v-if="candidate.reason" class="text-xs">
                                    {{
                                        t(
                                            `channels::channels.wizard.reason.${candidate.reason}`,
                                        )
                                    }}
                                </span>
                            </TableCell>
                            <TableCell>
                                <template v-if="candidate.matched_product_id">
                                    {{ candidate.matched_product_sku }}
                                    {{ candidate.matched_product_name }}
                                </template>
                                <div
                                    v-else-if="
                                        can_manage &&
                                        candidate.decision === 'pending'
                                    "
                                    class="flex flex-col gap-1"
                                >
                                    <form
                                        class="flex gap-2"
                                        @submit.prevent="search(candidate.id)"
                                    >
                                        <Input
                                            v-model="terms[candidate.id]"
                                            maxlength="100"
                                            :placeholder="
                                                t(
                                                    'channels::channels.wizard.search_product',
                                                )
                                            "
                                        />
                                    </form>
                                    <Button
                                        v-for="product in found[candidate.id] ??
                                        []"
                                        :key="product.id"
                                        size="sm"
                                        variant="outline"
                                        @click="link(candidate.id, product.id)"
                                    >
                                        {{
                                            t(
                                                'channels::channels.wizard.link_product',
                                            )
                                        }}: {{ product.sku }} {{ product.name }}
                                    </Button>
                                </div>
                            </TableCell>
                            <TableCell>
                                {{
                                    t(
                                        `channels::channels.wizard.decision.${candidate.decision}`,
                                    )
                                }}
                                <Button
                                    v-if="
                                        can_manage &&
                                        candidate.decision === 'pending' &&
                                        bucket !== 'matched'
                                    "
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        post(
                                            `${run.id}/candidates/${candidate.id}/dismiss`,
                                        )
                                    "
                                >
                                    {{ t('channels::channels.wizard.dismiss') }}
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
                    @click="open(bucket, page - 1)"
                >
                    {{ t('channels::channels.links.previous') }}
                </Button>
                <span>{{ page }} / {{ lastPage }}</span>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="page >= lastPage"
                    @click="open(bucket, page + 1)"
                >
                    {{ t('channels::channels.links.next') }}
                </Button>
            </div>
        </template>
    </PageContainer>
</template>
