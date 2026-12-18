<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageSection from '@/components/PageSection.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';
import {
    activate as activateRoute,
    discard as discardRoute,
} from '@/routes/admin/billing/prices';

export type DraftChange = {
    key: string;
    currency: string;
    cycle: 'monthly' | 'yearly';
    from: string;
    to: string;
};

export type DraftRow = {
    version: number;
    rows: number;
    changed: DraftChange[];
    added: number;
    missing: number;
    activatable: boolean;
};

const props = defineProps<{
    draft: DraftRow;
    enabled: boolean;
    itemName: (key: string) => string;
}>();

const { t } = useI18n();

const form = useForm({ reason: '' });

const errorMessage = computed(
    () =>
        (form.errors as Record<string, string | undefined>).version ?? null,
);

function activate(): void {
    form.post(activateRoute.url(props.draft.version), {
        preserveScroll: true,
        onSuccess: () => form.reset('reason'),
    });
}

function discard(): void {
    form.post(discardRoute.url(props.draft.version), {
        preserveScroll: true,
        onSuccess: () => form.reset('reason'),
    });
}
</script>

<template>
    <PageSection class="flex flex-col gap-4">
        <div>
            <h2 class="text-lg font-medium">
                {{
                    t('billing::prices.admin.drafts.title', {
                        version: draft.version,
                    })
                }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    t('billing::prices.admin.drafts.summary', {
                        changed: draft.changed.length,
                        added: draft.added,
                    })
                }}
            </p>
        </div>

        <p
            v-if="draft.missing > 0"
            class="text-sm text-destructive"
            role="alert"
        >
            {{
                t('billing::prices.admin.drafts.missing', {
                    missing: draft.missing,
                })
            }}
        </p>
        <p
            v-else-if="!draft.activatable"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ t('billing::prices.admin.drafts.not_newer') }}
        </p>

        <PageSection v-if="draft.changed.length > 0" as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('billing::prices.admin.item') }}
                        </TableHead>
                        <TableHead>
                            {{ t('billing::prices.admin.drafts.from') }}
                        </TableHead>
                        <TableHead>
                            {{ t('billing::prices.admin.drafts.to') }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="change in draft.changed"
                        :key="`${change.key}-${change.currency}-${change.cycle}`"
                    >
                        <TableCell class="font-medium">
                            {{ itemName(change.key) }}
                            <span
                                class="block text-xs font-normal text-muted-foreground"
                            >
                                {{ change.currency }} ·
                                {{ t(`billing::prices.admin.${change.cycle}`) }}
                            </span>
                        </TableCell>
                        <TableCell class="text-muted-foreground tabular-nums">
                            {{ change.from }}
                        </TableCell>
                        <TableCell class="font-medium tabular-nums">
                            {{ change.to }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('billing::prices.admin.drafts.no_changes') }}
        </p>

        <form
            v-if="enabled"
            class="flex flex-col gap-3"
            @submit.prevent="activate"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('billing::prices.admin.drafts.warning') }}
            </p>
            <label class="flex max-w-xl flex-col gap-1 text-sm">
                <span class="font-medium">
                    {{ t('billing::prices.admin.drafts.reason') }}
                </span>
                <textarea
                    v-model="form.reason"
                    rows="2"
                    maxlength="500"
                    class="rounded-lg border px-3 py-2"
                />
                <span
                    v-if="form.errors.reason"
                    class="text-xs text-destructive"
                    role="alert"
                >
                    {{ form.errors.reason }}
                </span>
            </label>
            <p
                v-if="errorMessage"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ errorMessage }}
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="form.processing || !draft.activatable"
                >
                    {{ t('billing::prices.admin.drafts.activate') }}
                </button>
                <button
                    type="button"
                    class="h-10 rounded-lg border px-4 text-sm font-medium disabled:opacity-50"
                    :disabled="form.processing"
                    @click="discard"
                >
                    {{ t('billing::prices.admin.drafts.discard') }}
                </button>
            </div>
        </form>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('billing::prices.admin.drafts.disabled') }}
        </p>
    </PageSection>
</template>
