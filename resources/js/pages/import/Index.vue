<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { sample } from '@/routes/import';
import { index as migrationIndex } from '@/routes/import/migration';
import { show as showRun, store as storeRun } from '@/routes/import/runs';
import PageSection from '@/components/PageSection.vue';
import FormField from '@/components/FormField.vue';
import FormGrid from '@/components/FormGrid.vue';
import StepIndicator from '@/components/StepIndicator.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type TargetItem = {
    key: string;
    label: string;
    fields: {
        key: string;
        label: string;
        required: boolean;
        is_key: boolean;
    }[];
    profiles: {
        key: string;
        name: string;
        description: string;
        formats: string[];
    }[];
};

type RunItem = {
    id: number;
    target: string;
    target_label: string;
    status: string;
    original_name: string;
    rows: { total: number; created: number; updated: number; failed: number };
    created_at: string | null;
};

const props = defineProps<{
    runs: RunItem[];
    targets: TargetItem[];
    limits: { max_file_mb: number; max_rows: number };
    canRun: boolean;
    initialTarget: string | null;
}>();

const { t, formatDateTime, formatNumber } = useI18n();

const form = useForm<{ target: string; file: File | null; profile: string }>({
    target: props.initialTarget ?? props.targets[0]?.key ?? '',
    file: null,
    profile: '',
});

watch(
    () => form.target,
    () => {
        form.profile = '';
    },
);

const selectedTarget = computed(() =>
    props.targets.find((target) => target.key === form.target),
);

const fileFormat = computed(
    () => form.file?.name.split('.').pop()?.toLowerCase() ?? null,
);

const profileOptions = computed(() =>
    (selectedTarget.value?.profiles ?? []).filter(
        (item) =>
            fileFormat.value === null ||
            item.formats.includes(fileFormat.value),
    ),
);

watch(profileOptions, (options) => {
    if (!options.some((item) => item.key === form.profile)) {
        form.profile = '';
    }
});

const wizardSteps = computed(() => [
    { key: 'upload', label: t('import::import.wizard.steps.upload') },
    { key: 'columns', label: t('import::import.wizard.steps.columns') },
    { key: 'check', label: t('import::import.wizard.steps.check') },
    { key: 'start', label: t('import::import.wizard.steps.start') },
    { key: 'result', label: t('import::import.wizard.steps.result') },
]);

const onFile = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
};

const submit = (): void => {
    form.post(storeRun.url(), { forceFormData: true });
};
</script>

<template>
    <Head :title="t('import::import.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('import::import.title')"
            :description="t('import::import.description')"
        />

        <ActionLinkBar v-if="targets.length > 0">
            <ActionLink :href="migrationIndex.url()">
                {{ t('import::import.migration.link') }}
            </ActionLink>
        </ActionLinkBar>

        <PageSection
            as="p"
            v-if="targets.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('import::import.no_targets') }}
        </PageSection>

        <template v-else-if="canRun">
            <StepIndicator
                :label="t('import::import.wizard.label')"
                :steps="wizardSteps"
                :current="1"
            />

            <PageSection
                as="form"
                id="import-upload-form"
                :title="t('import::import.wizard.upload.title')"
                :description="t('import::import.wizard.upload.intro')"
                @submit.prevent="submit"
            >
                <FormGrid :columns="2">
                    <FormField
                        :label="t('import::import.upload.target')"
                        :error="form.errors.target"
                    >
                        <template #default="{ id }">
                            <NativeSelect :id="id" v-model="form.target">
                                <option
                                    v-for="target in targets"
                                    :key="target.key"
                                    :value="target.key"
                                >
                                    {{ target.label }}
                                </option>
                            </NativeSelect>
                        </template>
                    </FormField>

                    <FormField
                        v-if="profileOptions.length > 0"
                        :label="t('import::import.upload.profile')"
                        :error="form.errors.profile"
                    >
                        <template #default="{ id }">
                            <NativeSelect :id="id" v-model="form.profile">
                                <option value="">
                                    {{
                                        t('import::import.upload.profile_auto')
                                    }}
                                </option>
                                <option
                                    v-for="item in profileOptions"
                                    :key="item.key"
                                    :value="item.key"
                                >
                                    {{ item.name }}
                                </option>
                            </NativeSelect>
                        </template>
                    </FormField>
                </FormGrid>

                <PageSection v-if="selectedTarget" tone="muted">
                    <div class="grid gap-3">
                        <div class="space-y-1">
                            <h3 class="text-sm font-semibold">
                                {{
                                    t(
                                        'import::import.wizard.upload.sample_title',
                                    )
                                }}
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'import::import.wizard.upload.sample_help',
                                    )
                                }}
                            </p>
                        </div>
                        <ActionLinkBar>
                            <ActionLink
                                :href="sample.url(selectedTarget.key)"
                                native
                                :icon="Download"
                                data-test="import-sample"
                            >
                                {{
                                    t(
                                        'import::import.wizard.upload.sample_button',
                                    )
                                }}
                            </ActionLink>
                        </ActionLinkBar>
                        <div class="space-y-2">
                            <h3 class="text-sm font-semibold">
                                {{
                                    t(
                                        'import::import.wizard.upload.fields_title',
                                    )
                                }}
                            </h3>
                            <ul class="flex flex-wrap gap-2">
                                <li
                                    v-for="field in selectedTarget.fields"
                                    :key="field.key"
                                >
                                    <Badge
                                        :variant="
                                            field.required
                                                ? 'default'
                                                : 'outline'
                                        "
                                    >
                                        {{ field.label }}
                                        <span v-if="field.required">
                                            ·
                                            {{
                                                t(
                                                    'import::import.wizard.upload.required',
                                                )
                                            }}</span
                                        >
                                    </Badge>
                                </li>
                            </ul>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'import::import.wizard.upload.fields_help',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                </PageSection>

                <FormField
                    :label="t('import::import.wizard.upload.file_title')"
                    :hint="
                        t('import::import.upload.limits', {
                            size: formatNumber(limits.max_file_mb),
                            rows: formatNumber(limits.max_rows),
                        })
                    "
                    :error="form.errors.file"
                    required
                >
                    <template #default="{ id, describedBy }">
                        <input
                            :id="id"
                            type="file"
                            accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                            class="text-sm"
                            :aria-describedby="describedBy"
                            @change="onFile"
                        />
                    </template>
                </FormField>

                <p class="text-sm text-muted-foreground">
                    {{ t('import::import.upload.privacy') }}
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.file"
                    >
                        <Spinner v-if="form.processing" />
                        {{ t('import::import.upload.submit') }}
                    </Button>
                    <span class="text-sm text-muted-foreground">
                        {{
                            form.file
                                ? t(
                                      'import::import.wizard.upload.file_selected',
                                      {
                                          name: form.file.name,
                                      },
                                  )
                                : t('import::import.wizard.upload.next_hint')
                        }}
                    </span>
                </div>
            </PageSection>
        </template>

        <section class="grid gap-3">
            <h2 class="text-base font-semibold">
                {{ t('import::import.runs.title') }}
            </h2>

            <p v-if="runs.length === 0" class="text-sm text-muted-foreground">
                {{ t('import::import.runs.empty') }}
            </p>

            <PageSection as="div" flush v-else class="overflow-x-auto">
                <Table>
                    <caption class="sr-only">
                        {{ t('import::import.runs.title') }}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">
                                {{ t('import::import.runs.file') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.runs.target') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.runs.status') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.runs.rows') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.runs.date') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="run in runs" :key="run.id">
                            <TableCell>
                                <Link
                                    :href="showRun.url(run.id)"
                                    class="underline"
                                >
                                    {{ run.original_name }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ run.target_label }}</TableCell>
                            <TableCell>
                                <Badge variant="secondary">{{
                                    t(`import::import.status.${run.status}`)
                                }}</Badge>
                            </TableCell>
                            <TableCell>
                                {{ formatNumber(run.rows.total) }}
                            </TableCell>
                            <TableCell>
                                {{
                                    run.created_at
                                        ? formatDateTime(run.created_at)
                                        : ''
                                }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </section>
    </PageContainer>
</template>
