<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

type Metrics = Record<string, string | number>;

type Finding = {
    key: string;
    kind: string;
    severity: string;
    location_id: number;
    location_name: string | null;
    product_id: number;
    product_name: string | null;
    product_sku: string | null;
    metrics: Metrics;
    explanation: string | null;
    can_correct: boolean;
};

const props = defineProps<{
    findings: Finding[];
    total: number;
    truncated: boolean;
    analysed_pairs: number;
    generated_at: string;
    explained: boolean;
    note: string | null;
}>();

const { t, formatDateTime, formatQuantity } = useI18n();
const page = usePage();
const busy = ref<string | null>(null);

const error = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.proposal ?? null;
});

const quantityFields = [
    'quantity',
    'min_quantity',
    'shortage',
    'suggested_quantity',
    'average_daily_outflow',
    'recent_daily_outflow',
    'earlier_daily_outflow',
    'movement_quantity',
    'typical_quantity',
];

const metricValue = (key: string, value: string | number) => {
    if (quantityFields.includes(key)) {
        return formatQuantity(value);
    }

    if (key === 'movement_reason') {
        return t(`inventory::inventory.reasons.${value}`);
    }

    return String(value);
};

const tones: Record<string, 'danger' | 'warning' | 'neutral'> = {
    critical: 'danger',
    warning: 'warning',
    info: 'neutral',
};

const explain = () => {
    busy.value = 'explain';
    router.post(
        '/app/ai/stock/explain',
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};

const correct = (finding: Finding) => {
    if (!window.confirm(t('ai::ai.stock.confirm_correct'))) {
        return;
    }

    busy.value = finding.key;
    router.post(
        '/app/ai/stock/corrections',
        {
            location_id: finding.location_id,
            product_id: finding.product_id,
        },
        {
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};
</script>

<template>
    <Head :title="t('ai::ai.stock.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('ai::ai.stock.title')"
            :description="t('ai::ai.stock.description')"
        />

        <p
            v-if="error"
            class="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
            data-test="ai-stock-error"
        >
            {{ error }}
        </p>

        <p
            v-if="props.note"
            class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm"
            role="status"
            data-test="ai-stock-note"
        >
            {{ props.note }}
        </p>

        <PageSection :title="t('ai::ai.stock.total')">
            <div
                class="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                <p class="text-muted-foreground" data-test="ai-stock-summary">
                    {{ props.total }} · {{ t('ai::ai.stock.analysed') }}:
                    {{ props.analysed_pairs }} ·
                    {{ t('ai::ai.stock.generated_at') }}:
                    {{ formatDateTime(props.generated_at) }}
                </p>
                <Button
                    :disabled="
                        busy === 'explain' || props.findings.length === 0
                    "
                    data-test="ai-stock-explain"
                    @click="explain"
                >
                    {{
                        busy === 'explain'
                            ? t('ai::ai.stock.explain_busy')
                            : t('ai::ai.stock.explain')
                    }}
                </Button>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('ai::ai.stock.explain_note') }}
            </p>
            <p
                v-if="props.truncated"
                class="text-xs text-muted-foreground"
                data-test="ai-stock-truncated"
            >
                {{ t('ai::ai.stock.truncated') }}
            </p>
        </PageSection>

        <EmptyState
            v-if="props.findings.length === 0"
            compact
            :title="t('ai::ai.stock.empty')"
            data-test="ai-stock-empty"
        />

        <ul v-else class="flex flex-col gap-4" data-test="ai-stock-findings">
            <li
                v-for="finding in props.findings"
                :key="finding.key"
                class="flex flex-col gap-3 rounded-lg border p-4"
                :data-test="`ai-finding-${finding.key}`"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold">
                        {{ t(`ai::ai.stock.kinds.${finding.kind}`) }}
                    </h3>
                    <StatusBadge :tone="tones[finding.severity] ?? 'neutral'">
                        {{ t(`ai::ai.stock.severity.${finding.severity}`) }}
                    </StatusBadge>
                </div>

                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div class="flex flex-col">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('ai::ai.stock.product') }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                finding.product_name ?? `#${finding.product_id}`
                            }}
                            <span
                                v-if="finding.product_sku"
                                class="text-muted-foreground"
                            >
                                ({{ finding.product_sku }})
                            </span>
                        </dd>
                    </div>
                    <div class="flex flex-col">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('ai::ai.stock.location') }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                finding.location_name ??
                                `#${finding.location_id}`
                            }}
                        </dd>
                    </div>
                    <div
                        v-for="(value, key) in finding.metrics"
                        :key="key"
                        class="flex flex-col"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ t(`ai::ai.stock.fields.${key}`) }}
                        </dt>
                        <dd class="font-medium">
                            {{ metricValue(String(key), value) }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="finding.explanation"
                    class="rounded-md bg-muted/50 px-3 py-2 text-sm"
                    data-test="ai-finding-explanation"
                >
                    <p class="text-xs text-muted-foreground">
                        {{ t('ai::ai.stock.explanation_label') }}
                    </p>
                    <p class="whitespace-pre-line">{{ finding.explanation }}</p>
                </div>

                <div v-if="finding.can_correct" class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        :disabled="busy === finding.key"
                        data-test="ai-finding-correct"
                        @click="correct(finding)"
                    >
                        {{ t('ai::ai.stock.correct') }}
                    </Button>
                </div>
            </li>
        </ul>
    </PageContainer>
</template>
