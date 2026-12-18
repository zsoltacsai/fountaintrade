<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import StatusBadge from '@/components/StatusBadge.vue';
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
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import {
    canResend,
    isWaiting,
    listDeliveries,
    maxMessageCharacters,
    mergeDeliveries,
    recipientProblem,
    resendDelivery,
    sendDelivery,
    splitRecipients,
    statusTone,
} from '@/lib/invoiceDeliveries';
import type {
    DeliverySendResult,
    InvoiceDelivery,
} from '@/lib/invoiceDeliveries';

const props = withDefaults(
    defineProps<{
        invoiceId: number | null;
        invoiceNumber: string;
        canSend: boolean;
        pollMs?: number;
        maxPolls?: number;
    }>(),
    { pollMs: 5000, maxPolls: 24 },
);

const emit = defineEmits<{ close: [] }>();

const { t, formatDateTime } = useI18n();

const open = computed(() => props.invoiceId !== null);
const loading = ref(false);
const loadFailed = ref(false);
const deliveries = ref<InvoiceDelivery[]>([]);
const recipientsText = ref('');
const message = ref('');
const errors = ref<Record<string, string>>({});
const busy = ref(false);
const resendingId = ref<number | null>(null);
const notice = ref<string | null>(null);
const noticeIsError = ref(false);
const quotaWarning = ref<string | null>(null);

let timer: ReturnType<typeof setInterval> | null = null;
let polls = 0;

const waiting = computed(() =>
    deliveries.value.some((item) => isWaiting(item.status)),
);

function stopPolling(): void {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

function startPolling(): void {
    if (timer !== null) {
        return;
    }

    polls = 0;
    timer = setInterval(() => {
        polls += 1;

        if (polls > props.maxPolls || props.invoiceId === null) {
            stopPolling();

            return;
        }

        void refresh(false);
    }, props.pollMs);
}

async function refresh(showLoading = true): Promise<void> {
    const id = props.invoiceId;

    if (id === null) {
        return;
    }

    if (showLoading) {
        loading.value = true;
    }

    const result = await listDeliveries(id);

    if (props.invoiceId !== id) {
        return;
    }

    loading.value = false;

    if (result.kind === 'ok') {
        loadFailed.value = false;
        deliveries.value = result.deliveries;
    } else if (showLoading || deliveries.value.length === 0) {
        loadFailed.value = true;
    }
}

watch(waiting, (isWaitingNow) => {
    if (isWaitingNow) {
        startPolling();
    } else {
        stopPolling();
    }
});

watch(
    () => props.invoiceId,
    (id) => {
        stopPolling();
        deliveries.value = [];
        recipientsText.value = '';
        message.value = '';
        errors.value = {};
        notice.value = null;
        quotaWarning.value = null;
        loadFailed.value = false;

        if (id !== null) {
            void refresh();
        }
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);

function setNotice(text: string, isError: boolean): void {
    notice.value = text;
    noticeIsError.value = isError;
}

function applyResult(result: DeliverySendResult): boolean {
    errors.value = {};
    notice.value = null;
    quotaWarning.value = null;

    if (result.kind === 'ok') {
        deliveries.value = mergeDeliveries(deliveries.value, result.deliveries);
        quotaWarning.value = result.overQuota ? result.quotaWarning : null;
        setNotice(result.message, false);

        return true;
    }

    if (result.kind === 'invalid') {
        errors.value = result.errors;
    } else if (result.kind === 'throttled') {
        setNotice(
            result.message ?? t('invoicing::delivery.errors.rate_limited'),
            true,
        );
    } else if (result.kind === 'forbidden') {
        setNotice(t('invoicing::delivery.ui.notice.forbidden'), true);
    } else {
        setNotice(t('invoicing::delivery.ui.notice.generic'), true);
    }

    return false;
}

async function submit(): Promise<void> {
    const id = props.invoiceId;

    if (id === null || busy.value) {
        return;
    }

    const addresses = splitRecipients(recipientsText.value);
    errors.value = {};

    if (addresses.length === 0) {
        errors.value = {
            recipients: t('invoicing::delivery.errors.no_recipients'),
        };

        return;
    }

    const problem = recipientProblem(addresses);

    if (problem !== 'none') {
        errors.value = {
            recipients:
                problem === 'too_many'
                    ? t('invoicing::delivery.errors.too_many_recipients')
                    : t('invoicing::delivery.errors.invalid_recipient'),
        };

        return;
    }

    busy.value = true;

    const trimmed = message.value.trim();
    const result = await sendDelivery(
        id,
        { recipients: addresses, message: trimmed === '' ? null : trimmed },
        document.cookie,
    );

    busy.value = false;

    if (applyResult(result)) {
        recipientsText.value = '';
        message.value = '';
    }
}

async function resend(delivery: InvoiceDelivery): Promise<void> {
    const id = props.invoiceId;

    if (id === null || resendingId.value !== null) {
        return;
    }

    resendingId.value = delivery.id;
    const result = await resendDelivery(id, delivery.id, document.cookie);
    resendingId.value = null;

    if (!applyResult(result) && result.kind === 'invalid') {
        errors.value = {};
        setNotice(
            Object.values(result.errors)[0] ??
                t('invoicing::delivery.ui.notice.generic'),
            true,
        );
    }
}

function stamp(key: string, value: string | null): string | null {
    return value === null
        ? null
        : t(`invoicing::delivery.ui.history.${key}`, {
              at: formatDateTime(value),
          });
}

function timeLines(delivery: InvoiceDelivery): string[] {
    return [
        stamp('queued_at', delivery.queued_at),
        stamp('sent_at', delivery.sent_at),
        stamp('delivered_at', delivery.delivered_at),
        stamp('failed_at', delivery.failed_at),
    ].filter((line): line is string => line !== null);
}

const messageCount = computed(() => message.value.length);
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value: boolean) => !value && emit('close')"
    >
        <DialogContent
            class="max-h-[90vh] overflow-y-auto sm:max-w-2xl"
            data-test="delivery-dialog"
        >
            <DialogHeader>
                <DialogTitle>{{
                    t('invoicing::delivery.ui.title')
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        t('invoicing::delivery.ui.description', {
                            number: invoiceNumber,
                        })
                    }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="notice !== null"
                role="status"
                class="text-sm"
                :class="
                    noticeIsError ? 'text-destructive' : 'text-muted-foreground'
                "
                :data-test="
                    noticeIsError ? 'delivery-error' : 'delivery-notice'
                "
            >
                {{ notice }}
            </p>

            <Alert
                v-if="quotaWarning !== null"
                variant="warning"
                data-test="delivery-quota-warning"
            >
                <AlertDescription>{{ quotaWarning }}</AlertDescription>
            </Alert>

            <InputError
                v-if="errors.delivery"
                :message="errors.delivery"
                data-test="delivery-error-delivery"
            />

            <form
                v-if="canSend"
                class="grid gap-4"
                data-test="delivery-form"
                @submit.prevent="submit"
            >
                <div class="grid gap-2">
                    <Label for="delivery-recipients">{{
                        t('invoicing::delivery.ui.form.recipients')
                    }}</Label>
                    <Input
                        id="delivery-recipients"
                        v-model="recipientsText"
                        type="text"
                        autocomplete="off"
                        :aria-invalid="errors.recipients ? 'true' : undefined"
                        :aria-describedby="
                            errors.recipients
                                ? 'delivery-recipients-error'
                                : 'delivery-recipients-hint'
                        "
                        data-test="delivery-recipients"
                    />
                    <p
                        id="delivery-recipients-hint"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('invoicing::delivery.ui.form.recipients_hint') }}
                    </p>
                    <InputError
                        v-if="errors.recipients"
                        id="delivery-recipients-error"
                        :message="errors.recipients"
                        data-test="delivery-recipients-error"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="delivery-message">{{
                        t('invoicing::delivery.ui.form.message')
                    }}</Label>
                    <textarea
                        id="delivery-message"
                        v-model="message"
                        rows="3"
                        :maxlength="maxMessageCharacters"
                        class="rounded-lg border border-input bg-card px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 md:text-sm"
                        :aria-invalid="errors.message ? 'true' : undefined"
                        aria-describedby="delivery-message-hint"
                        data-test="delivery-message"
                    />
                    <p
                        id="delivery-message-hint"
                        class="text-xs text-muted-foreground"
                    >
                        {{
                            t('invoicing::delivery.ui.form.message_hint', {
                                max: maxMessageCharacters,
                            })
                        }}
                        <span aria-hidden="true">
                            {{ messageCount }}/{{ maxMessageCharacters }}
                        </span>
                    </p>
                    <InputError
                        v-if="errors.message"
                        :message="errors.message"
                        data-test="delivery-message-error"
                    />
                </div>

                <div>
                    <Button
                        type="submit"
                        :disabled="busy"
                        data-test="delivery-submit"
                    >
                        {{
                            busy
                                ? t('invoicing::delivery.ui.form.submitting')
                                : t('invoicing::delivery.ui.form.submit')
                        }}
                    </Button>
                </div>
            </form>
            <p
                v-else
                class="text-sm text-muted-foreground"
                data-test="delivery-read-only"
            >
                {{ t('invoicing::delivery.ui.notice.read_only') }}
            </p>

            <section
                class="grid gap-3"
                :aria-label="t('invoicing::delivery.ui.history.title')"
                data-test="delivery-history"
            >
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold">
                        {{ t('invoicing::delivery.ui.history.title') }}
                    </h3>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="loading"
                        data-test="delivery-refresh"
                        @click="refresh()"
                    >
                        {{ t('invoicing::delivery.ui.history.refresh') }}
                    </Button>
                </div>

                <div
                    v-if="loading && deliveries.length === 0"
                    class="grid gap-2"
                    role="status"
                    :aria-label="t('invoicing::delivery.ui.history.loading')"
                    data-test="delivery-loading"
                >
                    <Skeleton class="h-14 w-full" />
                    <Skeleton class="h-14 w-full" />
                </div>

                <Alert
                    v-else-if="loadFailed"
                    variant="destructive"
                    data-test="delivery-load-error"
                >
                    <AlertDescription class="flex flex-wrap items-center gap-2">
                        {{ t('invoicing::delivery.ui.history.load_error') }}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-test="delivery-retry"
                            @click="refresh()"
                        >
                            {{ t('invoicing::delivery.ui.history.retry') }}
                        </Button>
                    </AlertDescription>
                </Alert>

                <EmptyState
                    v-else-if="deliveries.length === 0"
                    compact
                    :description="t('invoicing::delivery.ui.history.empty')"
                    data-test="delivery-empty"
                />

                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="item in deliveries"
                        :key="item.id"
                        class="flex flex-col gap-1 rounded-lg border p-3 text-sm"
                        data-test="delivery-row"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span
                                class="font-medium"
                                data-test="delivery-recipient"
                            >
                                {{
                                    item.recipient ??
                                    t(
                                        'invoicing::delivery.ui.history.recipient_cleared',
                                    )
                                }}
                            </span>
                            <StatusBadge
                                :tone="statusTone(item.status)"
                                :data-status="item.status"
                                data-test="delivery-status"
                            >
                                {{ item.status_label }}
                            </StatusBadge>
                        </div>
                        <div
                            v-if="item.attempt_of_delivery_id !== null"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('invoicing::delivery.ui.history.resend_of') }}
                        </div>
                        <div
                            v-for="line in timeLines(item)"
                            :key="line"
                            class="text-xs text-muted-foreground"
                        >
                            {{ line }}
                        </div>
                        <div
                            v-if="item.failure_code"
                            class="font-mono text-xs text-destructive"
                            data-test="delivery-failure"
                        >
                            {{
                                t(
                                    'invoicing::delivery.ui.history.failure_code',
                                    {
                                        code: item.failure_code,
                                    },
                                )
                            }}
                        </div>
                        <div v-if="canSend && canResend(item)">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="
                                    resendingId !== null ||
                                    item.recipient_cleared
                                "
                                data-test="delivery-resend"
                                @click="resend(item)"
                            >
                                {{
                                    resendingId === item.id
                                        ? t(
                                              'invoicing::delivery.ui.history.resending',
                                          )
                                        : t(
                                              'invoicing::delivery.ui.history.resend',
                                          )
                                }}
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="delivery-close"
                    @click="emit('close')"
                >
                    {{ t('invoicing::delivery.ui.close') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
