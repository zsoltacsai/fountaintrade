<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { RequestPayload } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import {
    mappingPayload,
    missingRequiredFields,
    wizardStep,
    wizardStepNumber,
} from '@/lib/importWizard';
import type { WizardStep } from '@/lib/importWizard';
import { index as importIndex } from '@/routes/import';
import {
    cancel,
    dryRun,
    errors,
    resume,
    revert as revertRun,
    revertReport,
    show as showRun,
    start,
    validate,
} from '@/routes/import/runs';
import { destroy as destroyFile } from '@/routes/import/runs/file';
import {
    destroy as destroyTemplate,
    store as storeTemplate,
} from '@/routes/import/templates';
import { update as updateMapping } from '@/routes/import/runs/mapping';
import PageSection from '@/components/PageSection.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';
import StepIndicator from '@/components/StepIndicator.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type Rows = {
    total: number;
    current: number;
    created: number;
    updated: number;
    unchanged: number;
    skipped: number;
    profile_skipped: number;
    failed: number;
    warning: number;
    reverted: number;
    revert_skipped: number;
};

type Revert = {
    enabled: boolean;
    available: boolean;
    pending: number;
    until: string | null;
    reverted: number;
    skipped: number;
    reasons: { code: string; count: number; message: string }[];
    skipped_rows: { row_number: number; reason: string; message: string }[];
};

type Run = {
    id: number;
    target: string;
    target_label: string;
    status: string;
    phase: string | null;
    original_name: string;
    source_size: number;
    rows: Rows;
    failure_code: string | null;
    failure_message: string | null;
    file_available: boolean;
    stalled: boolean;
    created_at: string | null;
    finished_at: string | null;
    mapping: Record<string, number> | null;
    options: Record<string, string> | null;
    encoding: string | null;
    delimiter: string | null;
    format: string;
    sheet: string | null;
    sheets: { name: string; rows: number; columns: number }[] | null;
    profile: string | null;
    profile_name: string | null;
    header_row: number;
    file_issues: { code: string; column?: string; count?: number }[] | null;
    validated: boolean;
};

type Field = { key: string; label: string; required: boolean; is_key: boolean };

type TargetOption = {
    key: string;
    label: string;
    help: string | null;
    values: { value: string; label: string }[];
    default: string;
};

type Problem = {
    row_number: number;
    outcome: string;
    issues: {
        code: string;
        field: string | null;
        severity: string;
        message: string;
    }[];
};

type Template = {
    id: number;
    name: string;
    format_options: {
        encoding?: string | null;
        delimiter?: string | null;
        header_row?: number;
        sheet?: string | null;
    };
};

type Preview = {
    encoding: string | null;
    delimiter: string | null;
    sheet: string | null;
    header_row: number;
    headers: string[];
    rows: string[][];
    columns: number;
    error: string | null;
};

type ProfileItem = {
    key: string;
    name: string;
    description: string;
    formats: string[];
};

type ProfileState = {
    available: ProfileItem[];
    selected: string | null;
    mismatch: boolean;
    detected: (ProfileItem & { header_row: number }) | null;
};

const props = defineProps<{
    run: Run;
    previous_run: { id: number; finished_at: string | null } | null;
    fields: Field[];
    target_options: TargetOption[];
    profiles?: ProfileState;
    templates?: Template[];
    applied_template?: number | null;
    suggested_options?: Record<string, string>;
    problems: {
        data: Problem[];
        page: number;
        has_more: boolean;
        filter: string;
    };
    can: { manage: boolean };
    revert: Revert;
    preview?: Preview;
    suggested_mapping?: Record<string, number>;
}>();

const { t, formatDateTime, formatNumber } = useI18n();

const page = usePage();
const actionError = computed(() => {
    const errors = (page.props.errors ?? {}) as Record<
        string,
        string | undefined
    >;

    return (
        errors.import ??
        errors.mapping ??
        errors.profile ??
        errors.template ??
        null
    );
});

const encodings = [
    'UTF-8',
    'UTF-16LE',
    'UTF-16BE',
    'Windows-1250',
    'ISO-8859-2',
];
const delimiterTokens: Record<string, string> = {
    ';': 'semicolon',
    ',': 'comma',
    '\t': 'tab',
};

const engineOptions: { key: string; values: string[]; default: string }[] = [
    { key: 'on_existing', values: ['update', 'skip'], default: 'update' },
    { key: 'empty_value', values: ['ignore', 'clear'], default: 'ignore' },
    {
        key: 'error_policy',
        values: ['skip_invalid', 'require_clean'],
        default: 'skip_invalid',
    },
];

const mapping = reactive<Record<string, string>>({});
const options = reactive<Record<string, string>>({});
const encoding = ref('UTF-8');
const delimiter = ref('semicolon');
const headerRow = ref(1);
const sheet = ref('');
const profile = ref('');
const template = ref('');
const templateName = ref('');
const busy = ref(false);
const pollFailed = ref(false);
const editingColumns = ref(false);
const autoMapped = reactive<Record<string, string>>({});

const applyState = (): void => {
    const source = props.suggested_mapping ?? props.run.mapping ?? {};

    for (const field of props.fields) {
        mapping[field.key] =
            source[field.key] === undefined ? '' : String(source[field.key]);
    }

    for (const option of engineOptions) {
        options[option.key] = props.run.options?.[option.key] ?? option.default;
    }

    for (const option of props.target_options) {
        options[option.key] =
            props.suggested_options?.[option.key] ??
            props.run.options?.[option.key] ??
            option.default;
    }

    for (const field of props.fields) {
        const suggested = props.suggested_mapping?.[field.key];

        autoMapped[field.key] =
            suggested === undefined ? '' : String(suggested);
    }

    profile.value = props.profiles?.selected ?? '';
    template.value =
        props.applied_template === undefined || props.applied_template === null
            ? ''
            : String(props.applied_template);

    encoding.value = props.preview?.encoding ?? props.run.encoding ?? 'UTF-8';
    delimiter.value =
        delimiterTokens[
            props.preview?.delimiter ?? props.run.delimiter ?? ';'
        ] ?? 'semicolon';
    headerRow.value = props.preview?.header_row ?? props.run.header_row;
    sheet.value = props.preview?.sheet ?? props.run.sheet ?? '';
};

applyState();

watch(
    () => props.run.id,
    () => applyState(),
);

const status = computed(() => props.run.status);
const active = computed(() =>
    ['validating', 'dry_running', 'queued', 'running', 'reverting'].includes(
        status.value,
    ),
);
const editable = computed(
    () =>
        props.can.manage &&
        props.run.file_available &&
        [
            'uploaded',
            'mapped',
            'validated',
            'validation_failed',
            'dry_run_done',
        ].includes(status.value) &&
        props.preview !== undefined,
);
const isSpreadsheet = computed(() => props.run.format !== 'csv');
const hasMapping = computed(() => props.run.mapping !== null);
const showSummary = computed(
    () =>
        !['uploaded', 'mapped', 'expired'].includes(status.value) &&
        !(status.value === 'validation_failed' && props.run.rows.total === 0),
);
const canStart = computed(
    () =>
        props.can.manage &&
        props.run.validated &&
        ['validated', 'dry_run_done'].includes(status.value),
);
const progress = computed(() =>
    props.run.rows.total === 0
        ? 0
        : Math.min(
              100,
              Math.round((props.run.rows.current / props.run.rows.total) * 100),
          ),
);
const hasReport = computed(
    () => props.run.rows.failed > 0 || props.run.rows.warning > 0,
);

const revertAttempted = computed(
    () =>
        ['reverting', 'reverted', 'partially_reverted'].includes(
            status.value,
        ) || props.revert.reverted + props.revert.skipped > 0,
);
const showRevert = computed(
    () =>
        props.revert.enabled &&
        (props.revert.available || revertAttempted.value),
);

const step = computed<WizardStep>(() =>
    wizardStep(status.value, editingColumns.value && editable.value),
);

const stepNumber = computed(() => wizardStepNumber(step.value));

const wizardSteps = computed(() => [
    { key: 'upload', label: t('import::import.wizard.steps.upload') },
    { key: 'columns', label: t('import::import.wizard.steps.columns') },
    { key: 'check', label: t('import::import.wizard.steps.check') },
    { key: 'start', label: t('import::import.wizard.steps.start') },
    { key: 'result', label: t('import::import.wizard.steps.result') },
]);

const fieldLabels = computed(
    () =>
        Object.fromEntries(
            props.fields.map((field) => [field.key, field.label]),
        ) as Record<string, string>,
);

const missingRequired = computed(() =>
    missingRequiredFields(props.fields, mapping),
);

const isAutoMapped = (field: Field): boolean =>
    mapping[field.key] !== '' && autoMapped[field.key] === mapping[field.key];

const sampleValues = (field: Field): string => {
    const column = mapping[field.key];

    if (column === undefined || column === '' || !props.preview) {
        return '';
    }

    return props.preview.rows
        .map((row) => row[Number(column)] ?? '')
        .filter((cell) => cell.trim() !== '')
        .slice(0, 3)
        .join(' · ');
};

const delimiterLabels = computed<Record<string, string>>(() => ({
    semicolon: t('import::import.mapping.delimiters.semicolon'),
    comma: t('import::import.mapping.delimiters.comma'),
    tab: t('import::import.mapping.delimiters.tab'),
}));

const detectedSummary = computed(() => {
    if (!props.preview) {
        return '';
    }

    if (isSpreadsheet.value) {
        return t('import::import.wizard.columns.detected_sheet', {
            sheet: sheet.value,
            row: headerRow.value,
        });
    }

    return t('import::import.wizard.columns.detected_csv', {
        encoding: encoding.value,
        delimiter: delimiterLabels.value[delimiter.value] ?? delimiter.value,
        row: headerRow.value,
    });
});

const advancedOpen = computed(
    () => Boolean(props.preview?.error) || Boolean(props.profiles?.mismatch),
);

const problemSentence = (problem: Problem, issue: Problem['issues'][number]) =>
    issue.field && fieldLabels.value[issue.field] !== undefined
        ? t('import::import.wizard.problems.sentence', {
              row: problem.row_number,
              field: fieldLabels.value[issue.field],
              message: issue.message,
          })
        : t('import::import.wizard.problems.sentence_plain', {
              row: problem.row_number,
              message: issue.message,
          });

const hasProfiles = computed(() => (props.profiles?.available.length ?? 0) > 0);

const reloadPreview = (profileChanged = false): void => {
    router.get(
        showRun.url(props.run.id, {
            query: {
                encoding: encoding.value,
                delimiter: delimiter.value,
                ...(profileChanged ? {} : { header_row: headerRow.value }),
                ...(isSpreadsheet.value ? { sheet: sheet.value } : {}),
                ...(hasProfiles.value ? { profile: profile.value } : {}),
                ...(template.value !== '' ? { template: template.value } : {}),
            },
        }),
        {},
        {
            only: [
                'preview',
                'suggested_mapping',
                'suggested_options',
                'profiles',
                'templates',
                'applied_template',
                'target_options',
            ],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => applyState(),
        },
    );
};

const post = (
    url: string,
    method: 'post' | 'put' | 'delete' = 'post',
    data: RequestPayload = {},
    onSuccess?: () => void,
): void => {
    busy.value = true;

    const options = {
        preserveScroll: true,
        onSuccess,
        onFinish: () => {
            busy.value = false;
        },
    };

    if (method === 'delete') {
        router.delete(url, options);

        return;
    }

    router[method](url, data, options);
};

const saveMappingAndCheck = (): void => {
    const payload = mappingPayload(props.fields, mapping);

    post(
        updateMapping.url(props.run.id),
        'put',
        {
            mapping: payload,
            options: { ...options },
            encoding: encoding.value,
            delimiter: delimiter.value,
            header_row: headerRow.value,
            ...(isSpreadsheet.value ? { sheet: sheet.value } : {}),
            ...(hasProfiles.value ? { profile: profile.value } : {}),
        },
        () => {
            editingColumns.value = false;
            post(validate.url(props.run.id));
        },
    );
};

const chooseProfile = (key: string): void => {
    profile.value = key;
    template.value = '';
    reloadPreview(true);
};

const chooseTemplate = (id: string): void => {
    template.value = id;

    const chosen = props.templates?.find((item) => String(item.id) === id);

    if (chosen !== undefined) {
        const format = chosen.format_options;

        if (!isSpreadsheet.value && format.encoding) {
            encoding.value = format.encoding;
        }

        if (!isSpreadsheet.value && format.delimiter) {
            delimiter.value = format.delimiter;
        }

        if (format.header_row) {
            headerRow.value = format.header_row;
        }

        if (
            isSpreadsheet.value &&
            format.sheet &&
            props.run.sheets?.some((item) => item.name === format.sheet)
        ) {
            sheet.value = format.sheet;
        }
    }

    reloadPreview();
};

const saveTemplate = (): void => {
    if (templateName.value.trim() === '') {
        return;
    }

    post(storeTemplate.url(), 'post', {
        run_id: props.run.id,
        name: templateName.value,
    });
    templateName.value = '';
};

const removeTemplate = (): void => {
    if (
        template.value !== '' &&
        window.confirm(t('import::import.templates.delete_confirm'))
    ) {
        post(destroyTemplate.url(Number(template.value)), 'delete');
        template.value = '';
    }
};

const summaryKeys = computed(
    () =>
        [
            'created',
            'updated',
            'unchanged',
            'skipped',
            ...(props.run.rows.profile_skipped > 0
                ? (['profile_skipped'] as const)
                : []),
            'failed',
            'warning',
            ...(revertAttempted.value
                ? (['reverted', 'revert_skipped'] as const)
                : []),
        ] as const,
);

const startImport = (): void => {
    post(start.url(props.run.id));
};

const skippedRows = computed(
    () =>
        props.run.rows.unchanged +
        props.run.rows.skipped +
        props.run.rows.profile_skipped,
);

const confirmRevert = (): void => {
    if (window.confirm(t('import::import.revert.confirm'))) {
        post(revertRun.url(props.run.id));
    }
};

const removeFile = (): void => {
    if (window.confirm(t('import::import.delete_file_confirm'))) {
        post(destroyFile.url(props.run.id), 'delete');
    }
};

const filterProblems = (filter: string, page = 1): void => {
    router.get(
        showRun.url(props.run.id, { query: { filter, page } }),
        {},
        {
            only: ['problems'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

let timer: ReturnType<typeof setInterval> | null = null;
let removeNetworkListener: (() => void) | null = null;

const poll = (): void => {
    if (!active.value && !props.run.stalled) {
        return;
    }

    router.reload({
        only: ['run', 'problems', 'revert'],
        onSuccess: () => {
            pollFailed.value = false;
        },
    });
};

onMounted(() => {
    timer = setInterval(poll, 2000);
    removeNetworkListener = router.on('networkError', () => {
        pollFailed.value = true;
    });
});

onBeforeUnmount(() => {
    if (timer !== null) {
        clearInterval(timer);
    }

    removeNetworkListener?.();
});

const statusLabel = computed(() => t(`import::import.status.${status.value}`));
const sizeKb = computed(() =>
    formatNumber(Math.max(1, Math.round(props.run.source_size / 1024))),
);
</script>

<template>
    <Head :title="t('import::import.run.title', { name: run.original_name })" />

    <PageContainer>
        <Heading
            :title="run.original_name"
            :description="
                t('import::import.run.subtitle', {
                    target: run.target_label,
                    size: sizeKb,
                })
            "
        />

        <ActionLinkBar>
            <ActionLink :href="importIndex.url()">
                {{ t('import::import.back') }}
            </ActionLink>
            <Badge variant="secondary">{{ statusLabel }}</Badge>
        </ActionLinkBar>

        <StepIndicator
            v-if="stepNumber > 0"
            :label="t('import::import.wizard.label')"
            :steps="wizardSteps"
            :current="stepNumber"
        />

        <p v-if="run.profile_name" class="text-sm text-muted-foreground">
            {{
                t('import::import.profile.applied', { name: run.profile_name })
            }}
        </p>

        <PageSection
            as="p"
            tone="muted"
            v-if="previous_run"
            role="status"
            class="text-sm"
        >
            {{
                t('import::import.previous_run', {
                    date: previous_run.finished_at
                        ? formatDateTime(previous_run.finished_at)
                        : '',
                })
            }}
        </PageSection>

        <p
            v-if="run.failure_message"
            role="alert"
            class="rounded-lg border border-destructive p-3 text-sm text-destructive"
        >
            {{ run.failure_message }}
        </p>

        <p
            v-if="actionError"
            role="alert"
            class="rounded-lg border border-destructive p-3 text-sm text-destructive"
        >
            {{ actionError }}
        </p>

        <p v-if="pollFailed" role="alert" class="text-sm text-destructive">
            {{ t('import::import.poll_failed') }}
        </p>

        <PageSection
            as="p"
            v-if="
                !run.file_available &&
                ![
                    'completed',
                    'completed_with_errors',
                    'failed',
                    'cancelled',
                    'reverting',
                    'reverted',
                    'partially_reverted',
                ].includes(status)
            "
            role="status"
            class="text-sm"
        >
            {{ t('import::import.file_expired') }}
        </PageSection>

        <p
            v-else-if="!run.file_available"
            role="status"
            class="text-sm text-muted-foreground"
        >
            {{ t('import::import.file_deleted') }}
        </p>

        <section v-if="active" class="grid gap-2" aria-live="polite">
            <p class="text-sm font-medium">
                {{
                    t('import::import.progress', {
                        current: formatNumber(run.rows.current),
                        total: formatNumber(run.rows.total),
                    })
                }}
            </p>
            <div
                class="h-2 w-full overflow-hidden rounded bg-muted"
                role="progressbar"
                :aria-valuenow="progress"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div
                    class="h-full bg-primary"
                    :style="{ width: progress + '%' }"
                />
            </div>
        </section>

        <PageSection
            v-if="step === 'columns' && editable && preview"
            :title="t('import::import.wizard.columns.title')"
            :description="t('import::import.wizard.columns.help')"
        >
            <p
                v-if="preview.error"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ t(`import::issues.${preview.error}`) }}
            </p>

            <p v-else class="text-sm text-muted-foreground">
                {{ detectedSummary }}
            </p>

            <div v-if="hasProfiles && profiles" class="grid gap-2">
                <Label for="import-profile">{{
                    t('import::import.profile.title')
                }}</Label>
                <NativeSelect
                    id="import-profile"
                    v-model="profile"
                    @change="chooseProfile(profile)"
                >
                    <option value="">
                        {{ t('import::import.profile.none') }}
                    </option>
                    <option
                        v-for="item in profiles.available"
                        :key="item.key"
                        :value="item.key"
                    >
                        {{ item.name }}
                    </option>
                </NativeSelect>
                <p class="text-xs text-muted-foreground">
                    {{
                        profiles.available.find((item) => item.key === profile)
                            ?.description ?? t('import::import.profile.help')
                    }}
                </p>
                <PageSection
                    as="p"
                    tone="muted"
                    v-if="
                        profiles.detected && profile !== profiles.detected.key
                    "
                    role="status"
                    class="flex flex-wrap items-center gap-3 text-sm"
                >
                    {{
                        t('import::import.profile.detected', {
                            name: profiles.detected.name,
                            row: profiles.detected.header_row,
                        })
                    }}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="chooseProfile(profiles.detected.key)"
                    >
                        {{ t('import::import.profile.use_detected') }}
                    </Button>
                </PageSection>
                <p
                    v-if="profiles.mismatch"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ t('import::import.profile.mismatch') }}
                </p>
            </div>

            <PageSection as="div" flush>
                <Table>
                    <caption class="sr-only">
                        {{ t('import::import.wizard.steps.columns') }}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">
                                {{ t('import::import.wizard.columns.field') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.wizard.columns.column') }}
                            </TableHead>
                            <TableHead scope="col">
                                {{ t('import::import.wizard.columns.sample') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="field in fields" :key="field.key">
                            <TableCell class="align-top">
                                <Label
                                    :for="'map-' + field.key"
                                    class="font-medium"
                                    >{{ field.label }}</Label
                                >
                                <Badge
                                    v-if="field.required"
                                    variant="outline"
                                    class="ml-2"
                                >
                                    {{
                                        t(
                                            'import::import.wizard.columns.required',
                                        )
                                    }}
                                </Badge>
                                <span
                                    v-if="field.is_key"
                                    class="ml-1 text-xs text-muted-foreground"
                                >
                                    ({{ t('import::import.upload.key') }})
                                </span>
                            </TableCell>
                            <TableCell class="min-w-52 align-top">
                                <NativeSelect
                                    :id="'map-' + field.key"
                                    v-model="mapping[field.key]"
                                >
                                    <option value="">
                                        {{ t('import::import.mapping.skip') }}
                                    </option>
                                    <option
                                        v-for="(
                                            header, index
                                        ) in preview.headers"
                                        :key="index"
                                        :value="String(index)"
                                    >
                                        {{ header }}
                                    </option>
                                </NativeSelect>
                                <p
                                    v-if="isAutoMapped(field)"
                                    class="mt-1 text-xs text-primary"
                                >
                                    {{
                                        t('import::import.wizard.columns.auto')
                                    }}
                                </p>
                                <p
                                    v-else-if="
                                        field.required &&
                                        mapping[field.key] === ''
                                    "
                                    role="alert"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{
                                        t(
                                            'import::import.wizard.columns.unmapped',
                                        )
                                    }}
                                </p>
                            </TableCell>
                            <TableCell
                                class="align-top text-sm text-muted-foreground"
                            >
                                {{
                                    sampleValues(field) ||
                                    t('import::import.wizard.columns.no_sample')
                                }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>

            <div class="grid gap-2">
                <h3 class="text-sm font-semibold">
                    {{ t('import::import.mapping.preview') }}
                </h3>
                <PageSection as="div" flush>
                    <Table>
                        <caption class="sr-only">
                            {{ t('import::import.mapping.preview') }}
                        </caption>
                        <TableHeader>
                            <TableRow>
                                <TableHead
                                    v-for="(header, index) in preview.headers"
                                    :key="index"
                                    scope="col"
                                    class="p-2"
                                >
                                    {{ header }}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="(row, rowIndex) in preview.rows"
                                :key="rowIndex"
                            >
                                <TableCell
                                    v-for="(cell, cellIndex) in row"
                                    :key="cellIndex"
                                    class="p-2"
                                >
                                    {{ cell }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </PageSection>
            </div>

            <details
                class="rounded-lg border bg-muted/30 p-4"
                :open="advancedOpen"
                data-test="import-advanced"
            >
                <summary class="cursor-pointer text-sm font-semibold">
                    {{ t('import::import.wizard.columns.advanced') }}
                </summary>
                <div class="mt-4 grid gap-4">
                    <p class="text-sm text-muted-foreground">
                        {{ t('import::import.wizard.columns.advanced_help') }}
                    </p>
                    <div class="grid gap-2">
                        <Label for="import-template">{{
                            t('import::import.templates.title')
                        }}</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <NativeSelect
                                id="import-template"
                                :value="template"
                                :disabled="(templates?.length ?? 0) === 0"
                                @change="
                                    chooseTemplate(
                                        ($event.target as HTMLSelectElement)
                                            .value,
                                    )
                                "
                            >
                                <option value="">
                                    {{ t('import::import.templates.none') }}
                                </option>
                                <option
                                    v-for="item in templates ?? []"
                                    :key="item.id"
                                    :value="String(item.id)"
                                >
                                    {{ item.name }}
                                </option>
                            </NativeSelect>
                            <Button
                                v-if="template !== ''"
                                type="button"
                                size="sm"
                                variant="ghost"
                                :disabled="busy"
                                @click="removeTemplate"
                            >
                                {{ t('import::import.templates.delete') }}
                            </Button>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ t('import::import.templates.help') }}
                        </p>
                        <div
                            v-if="hasMapping"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <input
                                id="import-template-name"
                                v-model="templateName"
                                type="text"
                                maxlength="80"
                                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                :aria-label="t('import::import.templates.name')"
                                :placeholder="
                                    t('import::import.templates.name')
                                "
                            />
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :disabled="busy || templateName.trim() === ''"
                                @click="saveTemplate"
                            >
                                {{ t('import::import.templates.save') }}
                            </Button>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div v-if="isSpreadsheet" class="grid gap-2">
                            <Label for="import-sheet">{{
                                t('import::import.mapping.sheet')
                            }}</Label>
                            <NativeSelect
                                id="import-sheet"
                                v-model="sheet"
                                @change="reloadPreview()"
                            >
                                <option
                                    v-for="item in run.sheets ?? []"
                                    :key="item.name"
                                    :value="item.name"
                                >
                                    {{ item.name }}
                                </option>
                            </NativeSelect>
                        </div>
                        <div v-if="!isSpreadsheet" class="grid gap-2">
                            <Label for="import-encoding">{{
                                t('import::import.mapping.encoding')
                            }}</Label>
                            <NativeSelect
                                id="import-encoding"
                                v-model="encoding"
                                @change="reloadPreview()"
                            >
                                <option
                                    v-for="item in encodings"
                                    :key="item"
                                    :value="item"
                                >
                                    {{ item }}
                                </option>
                            </NativeSelect>
                        </div>
                        <div v-if="!isSpreadsheet" class="grid gap-2">
                            <Label for="import-delimiter">{{
                                t('import::import.mapping.delimiter')
                            }}</Label>
                            <NativeSelect
                                id="import-delimiter"
                                v-model="delimiter"
                                @change="reloadPreview()"
                            >
                                <option value="semicolon">
                                    {{
                                        t(
                                            'import::import.mapping.delimiters.semicolon',
                                        )
                                    }}
                                </option>
                                <option value="comma">
                                    {{
                                        t(
                                            'import::import.mapping.delimiters.comma',
                                        )
                                    }}
                                </option>
                                <option value="tab">
                                    {{
                                        t(
                                            'import::import.mapping.delimiters.tab',
                                        )
                                    }}
                                </option>
                            </NativeSelect>
                        </div>
                        <div class="grid gap-2">
                            <Label for="import-header-row">{{
                                t('import::import.mapping.header_row')
                            }}</Label>
                            <select
                                id="import-header-row"
                                v-model.number="headerRow"
                                class="h-10 rounded-lg border border-input bg-card px-3 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                                @change="reloadPreview()"
                            >
                                <option v-for="n in 20" :key="n" :value="n">
                                    {{ n }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <h3 class="text-sm font-semibold">
                        {{ t('import::import.wizard.columns.advanced_rules') }}
                    </h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div
                            v-for="option in engineOptions"
                            :key="option.key"
                            class="grid gap-1"
                        >
                            <Label :for="'opt-' + option.key">{{
                                t(`import::import.options.${option.key}.label`)
                            }}</Label>
                            <NativeSelect
                                :id="'opt-' + option.key"
                                v-model="options[option.key]"
                            >
                                <option
                                    v-for="value in option.values"
                                    :key="value"
                                    :value="value"
                                >
                                    {{
                                        t(
                                            `import::import.options.${option.key}.${value}`,
                                        )
                                    }}
                                </option>
                            </NativeSelect>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        `import::import.options.${option.key}.help`,
                                    )
                                }}
                            </p>
                        </div>
                        <div
                            v-for="option in target_options"
                            :key="option.key"
                            class="grid gap-1"
                        >
                            <Label :for="'opt-' + option.key">{{
                                option.label
                            }}</Label>
                            <NativeSelect
                                :id="'opt-' + option.key"
                                v-model="options[option.key]"
                            >
                                <option
                                    v-for="value in option.values"
                                    :key="value.value"
                                    :value="value.value"
                                >
                                    {{ value.label }}
                                </option>
                            </NativeSelect>
                            <p
                                v-if="option.help"
                                class="text-xs text-muted-foreground"
                            >
                                {{ option.help }}
                            </p>
                        </div>
                    </div>
                </div>
            </details>

            <p
                v-if="missingRequired.length > 0"
                role="alert"
                class="text-sm text-destructive"
            >
                {{
                    t('import::import.wizard.columns.missing_title', {
                        fields: missingRequired
                            .map((field) => field.label)
                            .join(', '),
                    })
                }}
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    :disabled="busy || missingRequired.length > 0"
                    data-test="import-save-and-check"
                    @click="saveMappingAndCheck"
                >
                    {{ t('import::import.wizard.columns.save_and_check') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            v-if="can.manage && step === 'check' && status !== 'validating'"
            :title="t('import::import.wizard.check.title')"
            :description="t('import::import.wizard.check.help')"
        >
            <p
                v-if="status === 'validation_failed'"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ t('import::import.wizard.check.failed') }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <Button
                    v-if="hasMapping && run.file_available"
                    type="button"
                    :disabled="busy"
                    data-test="import-validate"
                    @click="post(validate.url(run.id))"
                >
                    {{ t('import::import.wizard.check.run') }}
                </Button>
                <Button
                    v-if="editable"
                    type="button"
                    variant="outline"
                    :disabled="busy"
                    @click="editingColumns = true"
                >
                    {{ t('import::import.wizard.check.edit_columns') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            v-if="can.manage && step === 'start' && status !== 'dry_running'"
            :title="t('import::import.wizard.start.title')"
            :description="t('import::import.wizard.start.help')"
        >
            <ul class="grid gap-1 text-sm" data-test="import-overview">
                <li>
                    <strong>{{ formatNumber(run.rows.created) }}</strong>
                    {{ t('import::import.wizard.start.will_create') }}
                </li>
                <li>
                    <strong>{{ formatNumber(run.rows.updated) }}</strong>
                    {{ t('import::import.wizard.start.will_update') }}
                </li>
                <li>
                    <strong>{{ formatNumber(skippedRows) }}</strong>
                    {{ t('import::import.wizard.start.will_skip') }}
                </li>
                <li :class="run.rows.failed > 0 ? 'text-destructive' : ''">
                    <strong>{{ formatNumber(run.rows.failed) }}</strong>
                    {{ t('import::import.wizard.start.will_fail') }}
                </li>
            </ul>
            <p v-if="run.rows.failed > 0" class="text-sm text-muted-foreground">
                {{ t('import::import.wizard.start.failed_note') }}
            </p>
            <p v-if="revert.enabled" class="text-sm text-muted-foreground">
                {{ t('import::import.wizard.start.revert_note') }}
            </p>
            <p v-if="!canStart" role="alert" class="text-sm text-destructive">
                {{ t('import::import.wizard.start.blocked') }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <Button
                    v-if="canStart"
                    type="button"
                    :disabled="busy"
                    data-test="import-start"
                    @click="startImport"
                >
                    {{ t('import::import.wizard.start.start') }}
                </Button>
                <Button
                    v-if="!run.validated && hasMapping && run.file_available"
                    type="button"
                    :disabled="busy"
                    @click="post(validate.url(run.id))"
                >
                    {{ t('import::import.wizard.check.run') }}
                </Button>
                <Button
                    v-if="run.validated"
                    type="button"
                    variant="outline"
                    :disabled="busy"
                    @click="post(dryRun.url(run.id))"
                >
                    {{ t('import::import.actions.dry_run') }}
                </Button>
                <Button
                    v-if="editable"
                    type="button"
                    variant="ghost"
                    :disabled="busy"
                    @click="editingColumns = true"
                >
                    {{ t('import::import.wizard.check.edit_columns') }}
                </Button>
            </div>
            <p v-if="run.validated" class="text-xs text-muted-foreground">
                {{ t('import::import.wizard.start.dry_run_help') }}
            </p>
        </PageSection>

        <PageSection
            v-if="['progress', 'result', 'expired'].includes(step)"
            tone="muted"
            data-test="import-result"
        >
            <p
                v-if="status === 'queued' || status === 'running'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.running') }}
            </p>
            <p
                v-else-if="status === 'reverting'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.reverting') }}
            </p>
            <p
                v-else-if="status === 'completed'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.completed') }}
            </p>
            <p
                v-else-if="status === 'completed_with_errors'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.completed_with_errors') }}
            </p>
            <p
                v-else-if="status === 'failed'"
                role="alert"
                class="text-sm font-medium text-destructive"
            >
                {{ t('import::import.wizard.result.failed') }}
            </p>
            <p
                v-else-if="status === 'cancelled'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.cancelled') }}
            </p>
            <p
                v-else-if="status === 'reverted'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.reverted') }}
            </p>
            <p
                v-else-if="status === 'partially_reverted'"
                role="status"
                class="text-sm font-medium"
            >
                {{ t('import::import.wizard.result.partially_reverted') }}
            </p>
            <ActionLinkBar v-if="!active">
                <ActionLink :href="importIndex.url()">
                    {{ t('import::import.wizard.result.new_import') }}
                </ActionLink>
            </ActionLinkBar>
        </PageSection>

        <section v-if="can.manage" class="flex flex-wrap items-center gap-3">
            <Button
                v-if="['queued', 'running'].includes(status)"
                type="button"
                variant="outline"
                :disabled="busy"
                @click="post(cancel.url(run.id))"
            >
                {{ t('import::import.actions.cancel') }}
            </Button>
            <Button
                v-if="
                    (status === 'failed' &&
                        run.phase === 'apply' &&
                        run.file_available) ||
                    run.stalled
                "
                type="button"
                variant="outline"
                :disabled="busy"
                @click="post(resume.url(run.id))"
            >
                {{ t('import::import.actions.resume') }}
            </Button>
            <ActionLink v-if="hasReport" :href="errors.url(run.id)" native>
                {{ t('import::import.actions.report') }}
            </ActionLink>
            <Button
                v-if="run.file_available && !active"
                type="button"
                variant="ghost"
                :disabled="busy"
                @click="removeFile"
            >
                {{ t('import::import.actions.delete_file') }}
            </Button>
        </section>

        <p v-if="run.stalled" role="alert" class="text-sm text-destructive">
            {{ t('import::import.stalled') }}
        </p>

        <section v-if="showSummary" class="grid gap-3">
            <h2 class="text-base font-semibold">
                {{ t('import::import.summary.title') }}
            </h2>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <PageSection as="div" v-for="key in summaryKeys" :key="key">
                    <dt class="text-xs text-muted-foreground">
                        {{ t(`import::import.summary.${key}`) }}
                    </dt>
                    <dd class="text-xl font-semibold">
                        {{ formatNumber(run.rows[key]) }}
                    </dd>
                </PageSection>
            </dl>

            <ul
                v-if="run.file_issues && run.file_issues.length > 0"
                class="text-sm text-muted-foreground"
            >
                <li v-for="(issue, index) in run.file_issues" :key="index">
                    {{
                        t(`import::issues.${issue.code}`, {
                            count: formatNumber(issue.count ?? 0),
                        })
                    }}
                    <span v-if="issue.column">: {{ issue.column }}</span>
                </li>
            </ul>
        </section>

        <section v-if="showRevert" class="grid gap-3">
            <h2 class="text-base font-semibold">
                {{ t('import::import.revert.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('import::import.revert.help') }}
            </p>
            <p v-if="revert.available && revert.until" class="text-sm">
                {{
                    t('import::import.revert.until', {
                        date: formatDateTime(revert.until),
                    })
                }}
            </p>
            <p v-if="status === 'reverting'" role="status" class="text-sm">
                {{ t('import::import.revert.running') }}
            </p>
            <p
                v-else-if="revertAttempted"
                role="status"
                class="text-sm font-medium"
            >
                {{
                    t('import::import.revert.result', {
                        reverted: formatNumber(revert.reverted),
                        skipped: formatNumber(revert.skipped),
                    })
                }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <Button
                    v-if="revert.available"
                    type="button"
                    variant="destructive"
                    :disabled="busy"
                    @click="confirmRevert"
                >
                    {{ t('import::import.actions.revert') }}
                </Button>
                <a
                    v-if="revert.skipped > 0"
                    :href="revertReport.url(run.id)"
                    class="text-sm underline"
                >
                    {{ t('import::import.revert.report') }}
                </a>
            </div>
            <div v-if="revert.skipped_rows.length > 0" class="grid gap-2">
                <h3 class="text-sm font-medium">
                    {{ t('import::import.revert.skipped_title') }}
                </h3>
                <ul class="grid gap-1 text-sm text-muted-foreground">
                    <li v-for="item in revert.reasons" :key="item.code">
                        {{ item.message }} ({{ formatNumber(item.count) }})
                    </li>
                </ul>
                <PageSection as="div" flush>
                    <Table>
                        <caption class="sr-only">
                            {{ t('import::import.revert.skipped_title') }}
                        </caption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col" class="px-3 py-2">
                                    {{ t('import::import.revert.row') }}
                                </TableHead>
                                <TableHead scope="col" class="px-3 py-2">
                                    {{ t('import::import.revert.reason') }}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="item in revert.skipped_rows"
                                :key="item.row_number"
                            >
                                <TableCell class="px-3 py-2">{{
                                    item.row_number
                                }}</TableCell>
                                <TableCell class="px-3 py-2">{{
                                    item.message
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </PageSection>
            </div>
        </section>

        <section v-if="showSummary" class="grid gap-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">
                    {{ t('import::import.problems.title') }}
                </h2>
                <div class="flex items-center gap-2">
                    <Label for="problem-filter" class="text-sm">{{
                        t('import::import.problems.filter')
                    }}</Label>
                    <NativeSelect
                        id="problem-filter"
                        :value="problems.filter"
                        @change="
                            filterProblems(
                                ($event.target as HTMLSelectElement).value,
                            )
                        "
                    >
                        <option value="all">
                            {{ t('import::import.problems.all') }}
                        </option>
                        <option value="errors">
                            {{ t('import::import.problems.errors') }}
                        </option>
                        <option value="warnings">
                            {{ t('import::import.problems.warnings') }}
                        </option>
                    </NativeSelect>
                </div>
            </div>

            <p
                v-if="problems.data.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('import::import.problems.empty') }}
            </p>

            <PageSection v-else as="div" tone="muted">
                <ul class="grid gap-2" data-test="import-problems">
                    <template
                        v-for="problem in problems.data"
                        :key="problem.row_number"
                    >
                        <li
                            v-for="(issue, index) in problem.issues"
                            :key="problem.row_number + '-' + index"
                            class="flex flex-wrap items-baseline gap-2 text-sm"
                        >
                            <Badge
                                :variant="
                                    issue.severity === 'error'
                                        ? 'danger'
                                        : 'warning'
                                "
                            >
                                {{
                                    issue.severity === 'error'
                                        ? t(
                                              'import::import.problems.severities.error',
                                          )
                                        : t(
                                              'import::import.problems.severities.warning',
                                          )
                                }}
                            </Badge>
                            <span>{{ problemSentence(problem, issue) }}</span>
                        </li>
                    </template>
                </ul>
            </PageSection>

            <div
                v-if="problems.page > 1 || problems.has_more"
                class="flex gap-2"
            >
                <Button
                    type="button"
                    variant="outline"
                    :disabled="problems.page <= 1"
                    @click="filterProblems(problems.filter, problems.page - 1)"
                >
                    {{ t('import::import.problems.previous') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!problems.has_more"
                    @click="filterProblems(problems.filter, problems.page + 1)"
                >
                    {{ t('import::import.problems.next') }}
                </Button>
            </div>
        </section>
    </PageContainer>
</template>
