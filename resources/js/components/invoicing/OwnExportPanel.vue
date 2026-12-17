<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageSection from '@/components/PageSection.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import {
    checkDownload,
    createExport,
    downloadUrl,
    guideUrl,
    isActive,
    listExports,
    startDownload,
    typesFor,
    validateRange,
    withExpiry,
} from '@/lib/ownExports';
import type {
    ExportStatus,
    ExportType,
    OwnExport,
    RangeKind,
    RangeProblem,
} from '@/lib/ownExports';

const props = withDefaults(
    defineProps<{
        canAudit: boolean;
        canPdf: boolean;
        pollMs?: number;
    }>(),
    { pollMs: 3000 },
);

const { t, formatDateTime } = useI18n();

const available = ref(false);
const loadFailed = ref(false);
const rows = ref<OwnExport[]>([]);

const types = computed(() =>
    typesFor({ audit: props.canAudit, pdf: props.canPdf }),
);
const type = ref<ExportType>(types.value[0] ?? 'pdf_bundle');
const rangeKind = ref<RangeKind>('date');
const includePrivate = ref(true);
let defaultsApplied = false;
const from = ref('');
const to = ref('');
const problem = ref<RangeProblem | null>(null);
const confirming = ref(false);
const submitting = ref(false);
const message = ref<string | null>(null);
const messageIsError = ref(false);

let timer: ReturnType<typeof setInterval> | null = null;

const typeLabels = computed<Record<ExportType, string>>(() => ({
    tax_audit: t('invoicing-own::exports.ui.type.tax_audit'),
    pdf_bundle: t('invoicing-own::exports.ui.type.pdf_bundle'),
}));

const statusLabels = computed<Record<ExportStatus, string>>(() => ({
    queued: t('invoicing-own::exports.ui.status.queued'),
    running: t('invoicing-own::exports.ui.status.running'),
    ready: t('invoicing-own::exports.ui.status.ready'),
    failed: t('invoicing-own::exports.ui.status.failed'),
    expired: t('invoicing-own::exports.ui.status.expired'),
}));

const problemLabels = computed<Record<RangeProblem, string>>(() => ({
    incomplete: t('invoicing-own::exports.ui.problem.incomplete'),
    order: t('invoicing-own::exports.ui.problem.order'),
    format: t('invoicing-own::exports.ui.problem.format'),
}));

const isAudit = computed(() => type.value === 'tax_audit');

const privacyText = computed(() => {
    if (!isAudit.value) {
        return t('invoicing-own::exports.ui.confirm.privacy_pdf');
    }

    return includePrivate.value
        ? t('invoicing-own::exports.ui.confirm.privacy_audit_with')
        : t('invoicing-own::exports.ui.confirm.privacy_audit_without');
});

const messageClass = computed(() =>
    messageIsError.value ? 'text-destructive' : 'text-muted-foreground',
);

const hasActive = computed(() =>
    rows.value.some((item) => isActive(item.status)),
);

function errorLabel(code: string | null): string | null {
    if (code === 'too_many_documents') {
        return t('invoicing-own::exports.ui.error.too_many_documents');
    }

    if (code === 'generation_failed') {
        return t('invoicing-own::exports.ui.error.generation_failed');
    }

    return code === null ? null : t('invoicing-own::exports.ui.error.generic');
}

function stamp(value: string | null): string {
    return value === null ? '' : formatDateTime(value);
}

function rangeText(item: OwnExport): string {
    return t('invoicing-own::exports.ui.list.range', {
        from: item.from,
        to: item.to,
    });
}

function documentsText(item: OwnExport): string {
    return t('invoicing-own::exports.ui.list.documents', {
        count: item.document_count ?? 0,
    });
}

function failedText(item: OwnExport): string {
    return t('invoicing-own::exports.ui.list.failed', {
        count: item.failed_count ?? 0,
    });
}

function createdText(item: OwnExport): string {
    return t('invoicing-own::exports.ui.list.created', {
        at: stamp(item.created_at),
    });
}

function expiresText(item: OwnExport): string {
    return t('invoicing-own::exports.ui.list.expires', {
        at: stamp(item.expires_at),
    });
}

async function refresh(): Promise<void> {
    const result = await listExports();

    if (result.kind === 'ok') {
        available.value = true;
        loadFailed.value = false;
        rows.value = result.exports.map(withExpiry);

        if (!defaultsApplied) {
            includePrivate.value = result.includePrivateBuyerDataDefault;
            defaultsApplied = true;
        }
    } else if (result.kind === 'unavailable') {
        available.value = false;
    } else if (!available.value) {
        available.value = true;
        loadFailed.value = true;
    }
}

function stopPolling(): void {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

watch(hasActive, (active) => {
    if (active && timer === null) {
        timer = setInterval(() => {
            void refresh();
        }, props.pollMs);
    } else if (!active) {
        stopPolling();
    }
});

onMounted(refresh);
onBeforeUnmount(stopPolling);

function review(): void {
    message.value = null;
    problem.value = validateRange(rangeKind.value, from.value, to.value);

    if (problem.value === null) {
        confirming.value = true;
    }
}

function setMessage(text: string, isError: boolean): void {
    message.value = text;
    messageIsError.value = isError;
}

async function download(item: OwnExport): Promise<void> {
    const check = await checkDownload(item.id);

    if (check.kind === 'ok') {
        message.value = null;
        startDownload(item.id);

        return;
    }

    if (check.kind === 'expired') {
        rows.value = rows.value.map((row) =>
            row.id === item.id
                ? { ...row, status: 'expired' as const, downloadable: false }
                : row,
        );
        setMessage(t('invoicing-own::exports.ui.download.expired'), true);
    } else if (check.kind === 'not_ready') {
        setMessage(t('invoicing-own::exports.ui.download.not_ready'), true);
    } else if (check.kind === 'unavailable') {
        setMessage(t('invoicing-own::exports.ui.error.forbidden'), true);
    } else {
        setMessage(t('invoicing-own::exports.ui.download.failed'), true);
    }

    await refresh();
}

async function submit(): Promise<void> {
    submitting.value = true;

    const result = await createExport(
        {
            type: type.value,
            range_kind: rangeKind.value,
            from: from.value.trim(),
            to: to.value.trim(),
            ...(isAudit.value
                ? { include_private_buyer_data: includePrivate.value }
                : {}),
        },
        document.cookie,
    );

    submitting.value = false;
    confirming.value = false;

    if (result.kind === 'ok') {
        rows.value = [
            withExpiry(result.export),
            ...rows.value.filter((item) => item.id !== result.export.id),
        ];
        setMessage(t('invoicing-own::exports.ui.notice.created'), false);

        return;
    }

    if (result.kind === 'invalid') {
        setMessage(
            result.message ?? t('invoicing-own::exports.ui.error.generic'),
            true,
        );
    } else if (result.kind === 'throttled') {
        setMessage(t('invoicing-own::exports.ui.error.throttled'), true);
    } else if (result.kind === 'forbidden') {
        setMessage(t('invoicing-own::exports.ui.error.forbidden'), true);
    } else {
        setMessage(t('invoicing-own::exports.ui.error.generic'), true);
    }
}
</script>

<template>
    <PageSection
        v-if="available"
        :title="t('invoicing-own::exports.ui.title')"
        :description="t('invoicing-own::exports.ui.intro')"
        data-test="own-export-panel"
    >
        <p class="text-sm">
            <a
                :href="guideUrl"
                class="font-medium underline underline-offset-4"
                data-test="own-guide-link"
                download
            >
                {{ t('invoicing-own::exports.ui.guide') }}
            </a>
        </p>

        <Alert
            v-if="loadFailed"
            variant="destructive"
            data-test="own-export-load-error"
        >
            <AlertDescription>{{
                t('invoicing-own::exports.ui.error.load')
            }}</AlertDescription>
        </Alert>

        <p
            v-if="message !== null"
            class="text-sm"
            :class="messageClass"
            :data-test="
                messageIsError ? 'own-export-error' : 'own-export-notice'
            "
        >
            {{ message }}
        </p>

        <form
            v-if="types.length > 0"
            class="grid gap-4 sm:grid-cols-2"
            data-test="own-export-form"
            @submit.prevent="review"
        >
            <div class="grid gap-2">
                <Label for="own-export-type">{{
                    t('invoicing-own::exports.ui.form.type')
                }}</Label>
                <NativeSelect
                    id="own-export-type"
                    v-model="type"
                    data-test="own-export-type"
                >
                    <option
                        v-for="option in types"
                        :key="option"
                        :value="option"
                    >
                        {{ typeLabels[option] }}
                    </option>
                </NativeSelect>
            </div>

            <div class="grid gap-2">
                <Label for="own-export-range-kind">{{
                    t('invoicing-own::exports.ui.form.range')
                }}</Label>
                <NativeSelect
                    id="own-export-range-kind"
                    v-model="rangeKind"
                    data-test="own-export-range-kind"
                >
                    <option value="date">
                        {{ t('invoicing-own::exports.ui.form.range_date') }}
                    </option>
                    <option value="number">
                        {{ t('invoicing-own::exports.ui.form.range_number') }}
                    </option>
                </NativeSelect>
            </div>

            <div class="grid gap-2">
                <Label for="own-export-from">{{
                    rangeKind === 'date'
                        ? t('invoicing-own::exports.ui.form.from_date')
                        : t('invoicing-own::exports.ui.form.from_number')
                }}</Label>
                <Input
                    id="own-export-from"
                    v-model="from"
                    :type="rangeKind === 'date' ? 'date' : 'text'"
                    data-test="own-export-from"
                />
            </div>

            <div class="grid gap-2">
                <Label for="own-export-to">{{
                    rangeKind === 'date'
                        ? t('invoicing-own::exports.ui.form.to_date')
                        : t('invoicing-own::exports.ui.form.to_number')
                }}</Label>
                <Input
                    id="own-export-to"
                    v-model="to"
                    :type="rangeKind === 'date' ? 'date' : 'text'"
                    data-test="own-export-to"
                />
            </div>

            <div v-if="isAudit" class="flex items-center gap-2 sm:col-span-2">
                <input
                    id="own-export-private"
                    v-model="includePrivate"
                    type="checkbox"
                    class="size-4"
                    data-test="own-export-private"
                />
                <Label for="own-export-private">{{
                    t('invoicing-own::exports.ui.form.private_data')
                }}</Label>
            </div>

            <p
                v-if="problem !== null"
                class="text-sm text-destructive sm:col-span-2"
                data-test="own-export-problem"
            >
                {{ problemLabels[problem] }}
            </p>

            <div class="sm:col-span-2">
                <Button type="submit" data-test="own-export-submit">
                    {{ t('invoicing-own::exports.ui.form.submit') }}
                </Button>
            </div>
        </form>

        <div
            v-if="rows.length === 0"
            class="text-sm text-muted-foreground"
            data-test="own-export-empty"
        >
            {{ t('invoicing-own::exports.ui.list.empty') }}
        </div>

        <ul v-else class="flex flex-col gap-3" data-test="own-export-list">
            <li
                v-for="item in rows"
                :key="item.id"
                class="flex flex-col gap-1 rounded-lg border p-3 text-sm"
                data-test="own-export-row"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ typeLabels[item.type] }}</span>
                    <span data-test="own-export-status">{{
                        statusLabels[item.status]
                    }}</span>
                </div>
                <div class="text-muted-foreground">
                    {{ rangeText(item) }}
                </div>
                <div
                    v-if="item.document_count !== null"
                    class="text-muted-foreground"
                >
                    {{ documentsText(item) }}
                </div>
                <div
                    v-if="item.failed_count"
                    class="text-destructive"
                    data-test="own-export-failed-count"
                >
                    {{ failedText(item) }}
                </div>
                <div
                    v-if="errorLabel(item.error_code) !== null"
                    class="text-destructive"
                    data-test="own-export-row-error"
                >
                    {{ errorLabel(item.error_code) }}
                </div>
                <div v-if="item.created_at" class="text-muted-foreground">
                    {{ createdText(item) }}
                </div>
                <div
                    v-if="item.downloadable && item.expires_at"
                    class="text-muted-foreground"
                >
                    {{ expiresText(item) }}
                </div>
                <div v-if="item.downloadable">
                    <a
                        :href="downloadUrl(item.id)"
                        class="font-medium underline underline-offset-4"
                        data-test="own-export-download"
                        download
                        @click.prevent="download(item)"
                    >
                        {{ t('invoicing-own::exports.ui.list.download') }}
                    </a>
                </div>
            </li>
        </ul>

        <Dialog
            :open="confirming"
            @update:open="(open: boolean) => !open && (confirming = false)"
        >
            <DialogContent data-test="own-export-confirm-dialog">
                <DialogHeader>
                    <DialogTitle>{{
                        t('invoicing-own::exports.ui.confirm.title')
                    }}</DialogTitle>
                    <DialogDescription>{{
                        t('invoicing-own::exports.ui.confirm.body', {
                            type: typeLabels[type],
                            from: from.trim(),
                            to: to.trim(),
                        })
                    }}</DialogDescription>
                </DialogHeader>
                <p class="text-sm" data-test="own-export-confirm-privacy">
                    {{ privacyText }}
                </p>
                <DialogFooter class="gap-2">
                    <Button
                        variant="outline"
                        data-test="own-export-confirm-cancel"
                        @click="confirming = false"
                    >
                        {{ t('invoicing-own::exports.ui.confirm.cancel') }}
                    </Button>
                    <Button
                        :disabled="submitting"
                        data-test="own-export-confirm-submit"
                        @click="submit"
                    >
                        {{ t('invoicing-own::exports.ui.confirm.accept') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </PageSection>
</template>
