<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import CompanyStepForm from '@/components/onboarding/CompanyStepForm.vue';
import InvoicingModeStepForm from '@/components/onboarding/InvoicingModeStepForm.vue';
import LocationStepForm from '@/components/onboarding/LocationStepForm.vue';
import ReceiptStepForm from '@/components/onboarding/ReceiptStepForm.vue';
import RegionStepForm from '@/components/onboarding/RegionStepForm.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import StepIndicator from '@/components/StepIndicator.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { dashboard } from '@/routes';
import { dismiss, restore, skip } from '@/routes/core/onboarding';
import type { OnboardingOverview, OnboardingStepStatus } from '@/types';

const props = defineProps<{
    overview: OnboardingOverview;
}>();

const { t } = useI18n();

const forms: Record<string, Component> = {
    company: CompanyStepForm,
    region: RegionStepForm,
    receipt: ReceiptStepForm,
    invoicing: InvoicingModeStepForm,
    location: LocationStepForm,
};

const tones: Record<OnboardingStepStatus, 'success' | 'neutral' | 'warning'> = {
    completed: 'success',
    skipped: 'neutral',
    pending: 'warning',
};

const steps = computed(() => props.overview.steps);
const hasPending = computed(() =>
    steps.value.some((step) => step.status === 'pending'),
);

const activeKey = ref<string | null>(
    steps.value.find((step) => step.status === 'pending')?.key ??
        steps.value[0]?.key ??
        null,
);

const activeIndex = computed(() =>
    steps.value.findIndex((step) => step.key === activeKey.value),
);
const active = computed(() => steps.value[activeIndex.value] ?? null);
const isLast = computed(
    () =>
        !steps.value.some(
            (step, index) =>
                index !== activeIndex.value && step.status === 'pending',
        ),
);
const indicatorSteps = computed(() =>
    steps.value.map((step) => ({ key: step.key, label: step.title })),
);
const processing = ref(false);
const sectionRef = ref<{ $el: HTMLElement } | null>(null);

function advance(): void {
    const list = steps.value;
    const next =
        list.slice(activeIndex.value + 1).find((s) => s.status === 'pending') ??
        list.find(
            (s, index) => index !== activeIndex.value && s.status === 'pending',
        ) ??
        list[activeIndex.value + 1];

    if (next) {
        activeKey.value = next.key;
        void nextTick(() => sectionRef.value?.$el?.focus());
    }
}

function skipActive(): void {
    if (!active.value) {
        return;
    }

    router.post(
        skip.url({ step: active.value.key }),
        {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: advance,
        },
    );
}

function closeGuide(): void {
    router.post(
        dismiss.url(),
        {},
        { onStart: () => (processing.value = true) },
    );
}

function reopenGuide(): void {
    router.delete(restore.url());
}
</script>

<template>
    <Head :title="t('core::onboarding.page.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::onboarding.page.title')"
            :description="t('core::onboarding.page.description')"
        />

        <EmptyState
            v-if="overview.dismissed"
            :title="t('core::onboarding.page.closed.title')"
            :description="t('core::onboarding.page.closed.description')"
            data-test="onboarding-closed"
        >
            <Button
                v-if="overview.can_manage"
                data-test="onboarding-reopen"
                @click="reopenGuide"
            >
                {{ t('core::onboarding.page.closed.reopen') }}
            </Button>
        </EmptyState>

        <EmptyState
            v-else-if="steps.length === 0"
            :title="t('core::onboarding.page.empty.title')"
            :description="t('core::onboarding.page.empty.description')"
            data-test="onboarding-empty"
        />

        <template v-else>
            <p
                class="text-sm text-muted-foreground"
                role="status"
                data-test="onboarding-progress"
            >
                {{
                    t('core::onboarding.page.progress', {
                        done: overview.done,
                        total: overview.total,
                    })
                }}
            </p>

            <StepIndicator
                :label="t('core::onboarding.page.steps_label')"
                :steps="indicatorSteps"
                :current="hasPending ? activeIndex + 1 : steps.length + 1"
            />

            <PageSection
                v-if="hasPending && active"
                ref="sectionRef"
                tabindex="-1"
                class="outline-none"
                :title="active.title"
                :description="active.description"
                tone="editing"
                data-test="onboarding-step"
                :data-step="active.key"
            >
                <template #actions>
                    <StatusBadge :tone="tones[active.status]">
                        {{ t(`core::onboarding.page.status.${active.status}`) }}
                    </StatusBadge>
                </template>

                <template v-if="active.can_apply">
                    <component
                        :is="forms[active.key]"
                        v-if="forms[active.key]"
                        :key="active.key"
                        :step="active"
                        :is-last="isLast"
                        @saved="advance"
                    >
                        <template #skip>
                            <Button
                                type="button"
                                variant="ghost"
                                :disabled="processing"
                                data-test="onboarding-skip"
                                @click="skipActive"
                            >
                                {{ t('core::onboarding.page.skip') }}
                            </Button>
                        </template>
                    </component>

                    <div v-else class="grid gap-4">
                        <p class="text-sm text-muted-foreground">
                            {{ t('core::onboarding.page.external_step') }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                v-if="active.settings_url"
                                as-child
                                variant="outline"
                            >
                                <Link :href="active.settings_url">
                                    {{
                                        t('core::onboarding.page.open_settings')
                                    }}
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                :disabled="processing"
                                data-test="onboarding-skip"
                                @click="skipActive"
                            >
                                {{ t('core::onboarding.page.skip') }}
                            </Button>
                        </div>
                    </div>
                </template>

                <div v-else class="grid gap-4" data-test="onboarding-read-only">
                    <p class="text-sm text-muted-foreground">
                        {{ t('core::onboarding.page.read_only') }}
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="active.settings_url"
                            as-child
                            variant="outline"
                        >
                            <Link :href="active.settings_url">
                                {{ t('core::onboarding.page.open_settings') }}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            data-test="onboarding-next"
                            @click="advance"
                        >
                            {{ t('core::onboarding.page.next') }}
                        </Button>
                    </div>
                </div>
            </PageSection>

            <PageSection v-else tone="muted" data-test="onboarding-done">
                <div class="flex items-start gap-3">
                    <CircleCheck
                        class="mt-0.5 size-5 shrink-0 text-success"
                        aria-hidden="true"
                    />
                    <div class="grid gap-3">
                        <div class="space-y-1">
                            <h2 class="text-section-title">
                                {{ t('core::onboarding.page.done.title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t('core::onboarding.page.done.description')
                                }}
                            </p>
                        </div>
                        <div>
                            <Button as-child>
                                <Link :href="dashboard()">
                                    {{
                                        t(
                                            'core::onboarding.page.done.dashboard',
                                        )
                                    }}
                                </Link>
                            </Button>
                        </div>
                    </div>
                </div>
            </PageSection>

            <div v-if="overview.can_manage" class="flex justify-end">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="processing"
                    data-test="onboarding-dismiss"
                    @click="closeGuide"
                >
                    {{ t('core::onboarding.page.dismiss') }}
                </Button>
            </div>
        </template>
    </PageContainer>
</template>
