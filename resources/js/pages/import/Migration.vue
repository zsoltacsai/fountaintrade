<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { index as importIndex } from '@/routes/import';
import { report } from '@/routes/import/migration';
import { show as showRun } from '@/routes/import/runs';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type StepRun = {
    id: number;
    status: string;
    original_name: string;
    finished_at: string | null;
    rows: {
        total: number;
        created: number;
        updated: number;
        unchanged: number;
        skipped: number;
        profile_skipped: number;
        failed: number;
        warning: number;
        reverted: number;
    };
};

type Step = {
    target: string;
    label: string;
    state: string;
    is_next: boolean;
    waiting_for: string[];
    last_run: StepRun | null;
    draft_run: { id: number; status: string } | null;
};

defineProps<{
    steps: Step[];
    complete: boolean;
    canRun: boolean;
}>();

const { t, formatDateTime, formatNumber } = useI18n();

const badgeVariant = (state: string): 'secondary' | 'destructive' | 'outline' =>
    state === 'needs_attention'
        ? 'destructive'
        : state === 'not_started'
          ? 'outline'
          : 'secondary';

const uploadUrl = (target: string): string =>
    `${importIndex.url()}?target=${encodeURIComponent(target)}#import-upload-form`;
</script>

<template>
    <Head :title="t('import::import.migration.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('import::import.migration.title')"
            :description="t('import::import.migration.description')"
        />

        <div class="flex flex-wrap items-center gap-4 text-sm">
            <Link :href="importIndex.url()" class="underline">
                {{ t('import::import.back') }}
            </Link>
            <a v-if="steps.length > 0" :href="report.url()" class="underline">
                {{ t('import::import.migration.report_download') }}
            </a>
        </div>

        <PageSection
            as="p"
            v-if="steps.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('import::import.migration.no_steps') }}
        </PageSection>

        <PageSection as="p" v-else-if="complete" role="status" class="text-sm">
            {{ t('import::import.migration.complete') }}
        </PageSection>

        <ol class="grid gap-4">
            <li
                v-for="(step, index) in steps"
                :key="step.target"
                class="grid gap-3 rounded-lg border p-4"
                :class="step.is_next ? 'border-primary' : 'border-border'"
                :aria-current="step.is_next ? 'step' : undefined"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">
                        <span class="text-muted-foreground">
                            {{
                                t('import::import.migration.step', {
                                    number: index + 1,
                                })
                            }}
                            ·
                        </span>
                        {{ step.label }}
                    </h2>
                    <div class="flex items-center gap-2">
                        <Badge v-if="step.is_next" variant="default">
                            {{ t('import::import.migration.next') }}
                        </Badge>
                        <Badge :variant="badgeVariant(step.state)">
                            {{
                                t(
                                    `import::import.migration.states.${step.state}`,
                                )
                            }}
                        </Badge>
                    </div>
                </div>

                <p
                    v-if="step.waiting_for.length > 0"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t('import::import.migration.waiting', {
                            targets: step.waiting_for.join(', '),
                        })
                    }}
                </p>

                <div v-if="step.last_run" class="grid gap-1 text-sm">
                    <p>
                        <Link
                            :href="showRun.url(step.last_run.id)"
                            class="underline"
                        >
                            {{
                                t('import::import.migration.last_run', {
                                    file: step.last_run.original_name,
                                })
                            }}
                        </Link>
                        <span
                            v-if="step.last_run.finished_at"
                            class="text-muted-foreground"
                        >
                            ·
                            {{
                                t('import::import.migration.finished', {
                                    date: formatDateTime(
                                        step.last_run.finished_at,
                                    ),
                                })
                            }}
                        </span>
                    </p>
                    <p class="text-muted-foreground">
                        {{
                            t('import::import.migration.rows', {
                                created: formatNumber(
                                    step.last_run.rows.created,
                                ),
                                updated: formatNumber(
                                    step.last_run.rows.updated,
                                ),
                                unchanged: formatNumber(
                                    step.last_run.rows.unchanged,
                                ),
                                skipped: formatNumber(
                                    step.last_run.rows.skipped,
                                ),
                                failed: formatNumber(step.last_run.rows.failed),
                            })
                        }}
                    </p>
                    <p
                        v-if="step.last_run.rows.profile_skipped > 0"
                        class="text-muted-foreground"
                    >
                        {{
                            t('import::import.migration.profile_skipped', {
                                count: formatNumber(
                                    step.last_run.rows.profile_skipped,
                                ),
                            })
                        }}
                    </p>
                    <p
                        v-if="step.last_run.rows.warning > 0"
                        class="text-muted-foreground"
                    >
                        {{
                            t('import::import.migration.warnings', {
                                count: formatNumber(step.last_run.rows.warning),
                            })
                        }}
                    </p>
                    <p
                        v-if="step.last_run.rows.reverted > 0"
                        class="text-muted-foreground"
                    >
                        {{
                            t('import::import.migration.reverted', {
                                count: formatNumber(
                                    step.last_run.rows.reverted,
                                ),
                            })
                        }}
                    </p>
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('import::import.migration.no_run') }}
                </p>

                <p v-if="step.draft_run" class="text-sm text-muted-foreground">
                    {{ t('import::import.migration.draft') }}
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    <Button v-if="step.draft_run" as-child size="sm">
                        <Link :href="showRun.url(step.draft_run.id)">
                            {{ t('import::import.migration.continue') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="canRun && step.state !== 'in_progress'"
                        as-child
                        size="sm"
                        :variant="step.draft_run ? 'outline' : 'default'"
                    >
                        <Link :href="uploadUrl(step.target)">
                            {{ t('import::import.migration.upload') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="step.last_run"
                        as-child
                        size="sm"
                        variant="outline"
                    >
                        <Link :href="showRun.url(step.last_run.id)">
                            {{ t('import::import.migration.open_run') }}
                        </Link>
                    </Button>
                </div>
            </li>
        </ol>
    </PageContainer>
</template>
