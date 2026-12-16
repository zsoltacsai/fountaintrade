<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import {
    complete,
    erase,
    exportMethod,
    extend,
    index,
    reject,
    responseLetters,
} from '@/routes/core/privacy-requests';
import PageContainer from '@/components/PageContainer.vue';

type PrivacyRequest = {
    id: number;
    type: string;
    status: 'open' | 'completed' | 'rejected';
    subject_type: string;
    subject_id: number | string;
    regime: string;
    channel: string;
    received_at: string;
    due_at: string;
    extended: boolean;
    completed_at: string | null;
    rejection_reason: string | null;
    overdue: boolean;
    days_left: number | null;
    outcome: Record<string, unknown>;
};

defineProps<{
    requests: PrivacyRequest[];
    pagination: { page: number; last_page: number; total: number };
    types: string[];
    channels: string[];
    rejectionReasons: string[];
}>();

const { t, formatDate } = useI18n();

const reasons = reactive<Record<number, string>>({});

const typeLabel = (type: string): string =>
    t(`core::privacy.requests.types.${type}`);

const channelLabel = (channel: string): string =>
    t(`core::privacy.requests.channels.${channel}`);

const reasonLabel = (reason: string): string =>
    t(`core::privacy.requests.reasons.${reason}`);

const subjectLabel = (request: PrivacyRequest): string =>
    t('core::privacy.requests.subject', {
        type: t(`core::privacy.requests.subjects.${request.subject_type}`),
        id: String(request.subject_id),
    });

const statusLabel = (status: string): string =>
    t(`core::privacy.requests.status.${status}`);

const deadlineLabel = (request: PrivacyRequest): string => {
    if (request.status !== 'open') {
        return request.completed_at === null
            ? ''
            : formatDate(request.completed_at);
    }

    if (request.overdue) {
        return t('core::privacy.requests.overdue', {
            date: formatDate(request.due_at),
        });
    }

    return t('core::privacy.requests.days_left', {
        days: request.days_left ?? 0,
        date: formatDate(request.due_at),
    });
};

const post = (url: string, data: Record<string, string> = {}): void => {
    router.post(url, data, { preserveScroll: true });
};

const rejectRequest = (request: PrivacyRequest): void => {
    const reason = reasons[request.id];

    if (reason === undefined || reason === '') {
        return;
    }

    post(reject.url(request.id), { reason });
};

const eraseRequest = (request: PrivacyRequest): void => {
    if (!window.confirm(t('core::privacy.requests.erase_confirm'))) {
        return;
    }

    post(erase.url(request.id));
};
</script>

<template>
    <Head :title="t('core::privacy.requests.title')" />

    <PageContainer>
        <Heading
            :title="t('core::privacy.requests.title')"
            :description="t('core::privacy.requests.description')"
        />

        <p
            v-if="requests.length === 0"
            class="text-sm text-muted-foreground"
            data-test="privacy-requests-empty"
        >
            {{ t('core::privacy.requests.empty') }}
        </p>

        <ul v-else class="grid gap-4">
            <li
                v-for="request in requests"
                :key="request.id"
                class="grid gap-3 rounded-lg border p-4"
                :data-test="`privacy-request-${request.id}`"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{
                        typeLabel(request.type)
                    }}</span>
                    <Badge
                        :variant="
                            request.status === 'open' ? 'default' : 'secondary'
                        "
                    >
                        {{ statusLabel(request.status) }}
                    </Badge>
                    <Badge v-if="request.overdue" variant="destructive">
                        {{ t('core::privacy.requests.overdue_badge') }}
                    </Badge>
                    <Badge v-if="request.extended" variant="outline">
                        {{ t('core::privacy.requests.extended') }}
                    </Badge>
                </div>

                <dl
                    class="grid gap-1 text-sm text-muted-foreground sm:grid-cols-2"
                >
                    <div>
                        {{ subjectLabel(request) }}
                    </div>
                    <div>
                        {{
                            t('core::privacy.requests.received', {
                                date: formatDate(request.received_at),
                                channel: channelLabel(request.channel),
                            })
                        }}
                    </div>
                    <div>{{ deadlineLabel(request) }}</div>
                    <div v-if="request.rejection_reason !== null">
                        {{ reasonLabel(request.rejection_reason) }}
                    </div>
                </dl>

                <div class="flex flex-wrap items-center gap-2">
                    <Button as-child variant="outline" size="sm">
                        <a
                            :href="responseLetters.url(request.id)"
                            data-test="response-letters"
                        >
                            {{ t('core::templates.actions.response') }}
                        </a>
                    </Button>
                </div>

                <div
                    v-if="request.status === 'open'"
                    class="flex flex-wrap items-center gap-2"
                >
                    <template
                        v-if="
                            request.type === 'access' ||
                            request.type === 'portability'
                        "
                    >
                        <Button as-child variant="outline" size="sm">
                            <a
                                :href="exportMethod.url(request.id)"
                                data-test="export-json"
                            >
                                {{ t('core::privacy.requests.actions.json') }}
                            </a>
                        </Button>
                        <Button as-child variant="outline" size="sm">
                            <a
                                :href="
                                    exportMethod.url(request.id, {
                                        query: { format: 'csv' },
                                    })
                                "
                                data-test="export-csv"
                            >
                                {{ t('core::privacy.requests.actions.csv') }}
                            </a>
                        </Button>
                    </template>
                    <Button
                        v-if="request.type === 'erasure'"
                        variant="destructive"
                        size="sm"
                        data-test="erase"
                        @click="eraseRequest(request)"
                    >
                        {{ t('core::privacy.requests.actions.erase') }}
                    </Button>
                    <Button
                        v-else
                        size="sm"
                        data-test="complete"
                        @click="post(complete.url(request.id))"
                    >
                        {{ t('core::privacy.requests.actions.complete') }}
                    </Button>
                    <Button
                        v-if="!request.extended"
                        variant="outline"
                        size="sm"
                        data-test="extend"
                        @click="post(extend.url(request.id))"
                    >
                        {{ t('core::privacy.requests.actions.extend') }}
                    </Button>
                    <select
                        v-model="reasons[request.id]"
                        class="h-8 rounded-md border border-input bg-background px-2 text-sm"
                        :aria-label="t('core::privacy.requests.actions.reason')"
                    >
                        <option value="">
                            {{ t('core::privacy.requests.actions.reason') }}
                        </option>
                        <option
                            v-for="reason in rejectionReasons"
                            :key="reason"
                            :value="reason"
                        >
                            {{ reasonLabel(reason) }}
                        </option>
                    </select>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="(reasons[request.id] ?? '') === ''"
                        data-test="reject"
                        @click="rejectRequest(request)"
                    >
                        {{ t('core::privacy.requests.actions.reject') }}
                    </Button>
                </div>
            </li>
        </ul>

        <nav
            v-if="pagination.last_page > 1"
            class="flex items-center justify-between text-sm"
            data-test="privacy-requests-pagination"
        >
            <Button
                v-if="pagination.page > 1"
                as-child
                variant="outline"
                size="sm"
            >
                <Link
                    :href="index.url({ query: { page: pagination.page - 1 } })"
                    preserve-scroll
                >
                    {{ t('core::privacy.requests.pagination.previous') }}
                </Link>
            </Button>
            <span v-else />
            <span class="text-muted-foreground">
                {{
                    t('core::privacy.requests.pagination.page', {
                        page: pagination.page,
                        last: pagination.last_page,
                    })
                }}
            </span>
            <Button
                v-if="pagination.page < pagination.last_page"
                as-child
                variant="outline"
                size="sm"
            >
                <Link
                    :href="index.url({ query: { page: pagination.page + 1 } })"
                    preserve-scroll
                >
                    {{ t('core::privacy.requests.pagination.next') }}
                </Link>
            </Button>
            <span v-else />
        </nav>
    </PageContainer>
</template>
