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

type Preview = Record<string, string | number | boolean | null>;

type PendingProposal = {
    id: number;
    action: string;
    preview: Preview;
    created_at: string;
    expires_at: string;
};

type RecentProposal = {
    id: number;
    action: string;
    status: string;
    reason: string | null;
    decided_at: string | null;
    created_at: string;
};

const props = defineProps<{
    pending: PendingProposal[];
    recent: RecentProposal[];
}>();

const { t, formatDateTime, formatQuantity } = useI18n();
const page = usePage();
const busy = ref<number | null>(null);

const error = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.proposal ?? null;
});

const quantityFields = ['current_quantity', 'change', 'resulting_quantity'];

const fieldValue = (key: string, value: string | number | boolean | null) => {
    if (value === null || value === '') {
        return '-';
    }

    if (quantityFields.includes(key)) {
        return formatQuantity(value as string | number);
    }

    return String(value);
};

const tones: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    executed: 'success',
    rejected: 'neutral',
    expired: 'neutral',
    failed: 'danger',
    pending: 'warning',
};

const decide = (proposal: PendingProposal, decision: 'approve' | 'reject') => {
    if (!window.confirm(t(`ai::ai.actions.confirm_${decision}`))) {
        return;
    }

    busy.value = proposal.id;
    router.post(
        `/app/ai/actions/${proposal.id}/${decision}`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};
</script>

<template>
    <Head :title="t('ai::ai.actions.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('ai::ai.actions.title')"
            :description="t('ai::ai.actions.description')"
        />

        <p
            v-if="error"
            class="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
            data-test="ai-actions-error"
        >
            {{ error }}
        </p>

        <PageSection :title="t('ai::ai.actions.pending')">
            <EmptyState
                v-if="props.pending.length === 0"
                compact
                :title="t('ai::ai.actions.empty')"
                data-test="ai-actions-empty"
            />
            <ul
                v-else
                class="flex flex-col gap-4"
                data-test="ai-actions-pending"
            >
                <li
                    v-for="proposal in props.pending"
                    :key="proposal.id"
                    class="flex flex-col gap-3 rounded-lg border p-4"
                    :data-test="`ai-proposal-${proposal.id}`"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3 class="text-sm font-semibold">
                            {{ t(`ai::ai.actions.types.${proposal.action}`) }}
                        </h3>
                        <span class="text-xs text-muted-foreground">
                            {{ t('ai::ai.actions.expires_at') }}:
                            {{ formatDateTime(proposal.expires_at) }}
                        </span>
                    </div>

                    <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        <div
                            v-for="(value, key) in proposal.preview"
                            :key="key"
                            class="flex flex-col"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ t(`ai::ai.actions.fields.${key}`) }}
                            </dt>
                            <dd class="font-medium">
                                {{ fieldValue(String(key), value) }}
                            </dd>
                        </div>
                    </dl>

                    <p class="text-xs text-muted-foreground">
                        {{ t('ai::ai.actions.preview_note') }}
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            :disabled="busy === proposal.id"
                            data-test="ai-proposal-approve"
                            @click="decide(proposal, 'approve')"
                        >
                            {{ t('ai::ai.actions.approve') }}
                        </Button>
                        <Button
                            variant="outline"
                            :disabled="busy === proposal.id"
                            data-test="ai-proposal-reject"
                            @click="decide(proposal, 'reject')"
                        >
                            {{ t('ai::ai.actions.reject') }}
                        </Button>
                    </div>
                </li>
            </ul>
        </PageSection>

        <PageSection :title="t('ai::ai.actions.recent')">
            <p
                v-if="props.recent.length === 0"
                class="text-sm text-muted-foreground"
                data-test="ai-actions-recent-empty"
            >
                {{ t('ai::ai.actions.recent_empty') }}
            </p>
            <ul
                v-else
                class="flex flex-col gap-2 text-sm"
                data-test="ai-actions-recent"
            >
                <li
                    v-for="proposal in props.recent"
                    :key="proposal.id"
                    class="flex flex-wrap items-center justify-between gap-2"
                >
                    <span>
                        {{ t(`ai::ai.actions.types.${proposal.action}`) }}
                        <span class="text-muted-foreground">
                            ·
                            {{
                                formatDateTime(
                                    proposal.decided_at ?? proposal.created_at,
                                )
                            }}
                        </span>
                    </span>
                    <StatusBadge :tone="tones[proposal.status] ?? 'neutral'">
                        {{ t(`ai::ai.actions.status.${proposal.status}`) }}
                    </StatusBadge>
                </li>
            </ul>
        </PageSection>
    </PageContainer>
</template>
