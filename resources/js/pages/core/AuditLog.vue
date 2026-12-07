<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import { index as auditIndex } from '@/routes/core/audit';

type DetailValue = string | number | boolean | string[] | null;

type AuditEntry = {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: string | null;
    actor: {
        kind: 'user' | 'system' | 'unknown';
        id: number | null;
        name: string | null;
    };
    details: { key: string; value: DetailValue }[];
    occurred_at: string;
    occurred_at_formatted: string;
};

type Filters = {
    action: string | null;
    actor: number | null;
    from: string | null;
    to: string | null;
};

const props = defineProps<{
    entries: AuditEntry[];
    filters: Filters;
    page: number;
    hasMore: boolean;
    perPage: number;
    actions: string[];
    members: { id: number; name: string }[];
    retentionDays: number;
}>();

const { t } = useI18n();

const draft = reactive({
    action: props.filters.action ?? '',
    actor: props.filters.actor === null ? '' : String(props.filters.actor),
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const actionLabel = (action: string): string => {
    const translated = t(`core::audit.actions.${action.replaceAll('.', '_')}`);

    return translated.startsWith('core::audit.actions.') ? action : translated;
};

const fieldLabel = (key: string): string => {
    const translated = t(`core::audit.fields.${key}`);

    return translated.startsWith('core::audit.fields.') ? key : translated;
};

const listItemLabel = (item: string): string => {
    const translated = t(`core::permissions.labels.${item}`);

    return translated.startsWith('core::permissions.labels.')
        ? item
        : translated;
};

const actorLabel = (entry: AuditEntry): string => {
    if (entry.actor.kind === 'system') {
        return t('core::audit.actors.system');
    }

    if (entry.actor.kind === 'unknown') {
        return t('core::audit.actors.unknown');
    }

    return (
        entry.actor.name ??
        t('core::audit.actors.former', { id: entry.actor.id ?? 0 })
    );
};

const detailValue = (value: DetailValue): string => {
    if (typeof value === 'boolean') {
        return value ? t('core::audit.yes') : t('core::audit.no');
    }

    if (Array.isArray(value)) {
        return value.map((item) => listItemLabel(item)).join(', ');
    }

    return value === null ? '' : String(value);
};

const subjectLabel = (entry: AuditEntry): string | null =>
    entry.subject_type === null
        ? null
        : t('core::audit.subject', {
              type: entry.subject_type,
              id: entry.subject_id ?? '',
          });

const hasFilters = computed(
    () =>
        props.filters.action !== null ||
        props.filters.actor !== null ||
        props.filters.from !== null ||
        props.filters.to !== null,
);

const buildQuery = (
    source: {
        action: string | null;
        actor: string | number | null;
        from: string | null;
        to: string | null;
    },
    page: number,
): Record<string, string | number> => {
    const query: Record<string, string | number> = {};

    if (source.action !== null && source.action !== '') {
        query.action = source.action;
    }

    if (source.actor !== null && source.actor !== '') {
        query.actor = source.actor;
    }

    if (source.from !== null && source.from !== '') {
        query.from = source.from;
    }

    if (source.to !== null && source.to !== '') {
        query.to = source.to;
    }

    if (page > 1) {
        query.page = page;
    }

    return query;
};

const visit = (query: Record<string, string | number>): void => {
    router.get(auditIndex.url({ query }), {}, { preserveScroll: true });
};

const goToPage = (page: number): void => visit(buildQuery(props.filters, page));

const apply = (): void => visit(buildQuery(draft, 1));

const reset = (): void => {
    draft.action = '';
    draft.actor = '';
    draft.from = '';
    draft.to = '';
    visit({});
};
</script>

<template>
    <Head :title="t('core::audit.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
        <Heading
            :title="t('core::audit.title')"
            :description="t('core::audit.description')"
        />

        <form
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
            data-test="audit-filters"
            @submit.prevent="apply"
        >
            <div class="grid gap-2">
                <Label for="audit-action">{{
                    t('core::audit.filters.action')
                }}</Label>
                <select
                    id="audit-action"
                    v-model="draft.action"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">
                        {{ t('core::audit.filters.any_action') }}
                    </option>
                    <option
                        v-for="action in actions"
                        :key="action"
                        :value="action"
                    >
                        {{ actionLabel(action) }}
                    </option>
                </select>
            </div>

            <div class="grid gap-2">
                <Label for="audit-actor">{{
                    t('core::audit.filters.actor')
                }}</Label>
                <select
                    id="audit-actor"
                    v-model="draft.actor"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">
                        {{ t('core::audit.filters.any_actor') }}
                    </option>
                    <option
                        v-for="member in members"
                        :key="member.id"
                        :value="String(member.id)"
                    >
                        {{ member.name }}
                    </option>
                </select>
            </div>

            <div class="grid gap-2">
                <Label for="audit-from">{{
                    t('core::audit.filters.from')
                }}</Label>
                <Input id="audit-from" v-model="draft.from" type="date" />
            </div>

            <div class="grid gap-2">
                <Label for="audit-to">{{ t('core::audit.filters.to') }}</Label>
                <Input id="audit-to" v-model="draft.to" type="date" />
            </div>

            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4">
                <Button type="submit" data-test="audit-apply">
                    {{ t('core::audit.filters.apply') }}
                </Button>
                <Button
                    v-if="hasFilters"
                    type="button"
                    variant="outline"
                    data-test="audit-reset"
                    @click="reset"
                >
                    {{ t('core::audit.filters.reset') }}
                </Button>
            </div>
        </form>

        <p
            v-if="retentionDays > 0"
            class="text-xs text-muted-foreground"
            data-test="audit-retention"
        >
            {{ t('core::audit.retention', { days: retentionDays }) }}
        </p>

        <div
            v-if="entries.length === 0"
            class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border p-8 text-center"
            data-test="audit-empty"
        >
            <p class="font-medium">{{ t('core::audit.empty.title') }}</p>
            <p class="text-sm text-muted-foreground">
                {{ t('core::audit.empty.description') }}
            </p>
        </div>

        <ul v-else class="flex flex-col gap-3" data-test="audit-entries">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="flex flex-col gap-2 rounded-lg border border-border p-4 text-sm"
                :data-test="`audit-entry-${entry.id}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        {{ actionLabel(entry.action) }}
                        <Badge v-if="subjectLabel(entry)" variant="outline">
                            {{ subjectLabel(entry) }}
                        </Badge>
                    </p>
                    <time
                        class="text-muted-foreground"
                        :datetime="entry.occurred_at"
                    >
                        {{ entry.occurred_at_formatted }}
                    </time>
                </div>

                <p class="text-muted-foreground">
                    {{ t('core::audit.columns.who') }}:
                    <span class="text-foreground">{{ actorLabel(entry) }}</span>
                </p>

                <dl
                    v-if="entry.details.length > 0"
                    class="grid gap-x-4 gap-y-1 sm:grid-cols-[max-content_1fr]"
                >
                    <template v-for="detail in entry.details" :key="detail.key">
                        <dt class="text-muted-foreground">
                            {{ fieldLabel(detail.key) }}
                        </dt>
                        <dd class="break-words">
                            {{ detailValue(detail.value) }}
                        </dd>
                    </template>
                </dl>
            </li>
        </ul>

        <nav
            v-if="page > 1 || hasMore"
            class="flex items-center justify-between gap-3"
            data-test="audit-pagination"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="page <= 1"
                data-test="audit-previous"
                @click="goToPage(page - 1)"
            >
                {{ t('core::audit.pagination.previous') }}
            </Button>
            <span class="text-sm text-muted-foreground">
                {{ t('core::audit.pagination.page', { page }) }}
            </span>
            <Button
                type="button"
                variant="outline"
                :disabled="!hasMore"
                data-test="audit-next"
                @click="goToPage(page + 1)"
            >
                {{ t('core::audit.pagination.next') }}
            </Button>
        </nav>
    </div>
</template>
