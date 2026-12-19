<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ListChecks } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useI18n } from '@/composables/useI18n';
import { dismiss, index } from '@/routes/core/onboarding';
import type { OnboardingSummary } from '@/types';

const props = defineProps<{
    summary: OnboardingSummary;
}>();

const { t } = useI18n();
const processing = ref(false);

const percent = computed(() =>
    props.summary.total === 0
        ? 0
        : Math.round((props.summary.done / props.summary.total) * 100),
);

function hide(): void {
    router.post(
        dismiss.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Card class="min-w-0" data-test="onboarding-card">
        <CardHeader class="flex-row items-center gap-3">
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary-soft-foreground"
            >
                <ListChecks class="size-5" aria-hidden="true" />
            </span>
            <CardTitle as="h2">{{
                t('core::onboarding.card.title')
            }}</CardTitle>
        </CardHeader>
        <CardContent class="grid gap-4">
            <p class="text-sm text-muted-foreground">
                {{
                    t('core::onboarding.card.description', {
                        remaining: summary.remaining,
                        done: summary.done,
                        total: summary.total,
                    })
                }}
            </p>
            <div
                class="h-2 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuemin="0"
                :aria-valuemax="summary.total"
                :aria-valuenow="summary.done"
                :aria-label="t('core::onboarding.card.title')"
            >
                <div
                    class="h-full rounded-full bg-primary"
                    :style="{ width: `${percent}%` }"
                />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button as-child data-test="onboarding-card-continue">
                    <Link :href="index.url()">
                        {{ t('core::onboarding.card.continue') }}
                    </Link>
                </Button>
                <Button
                    v-if="summary.can_manage"
                    type="button"
                    variant="ghost"
                    :disabled="processing"
                    data-test="onboarding-card-dismiss"
                    @click="hide"
                >
                    {{ t('core::onboarding.card.dismiss') }}
                </Button>
            </div>
        </CardContent>
    </Card>
</template>
