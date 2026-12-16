<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import {
    cancel,
    request as requestDeletion,
} from '@/routes/core/tenant-lifecycle/deletion';
import {
    download,
    request as requestExport,
} from '@/routes/core/tenant-lifecycle/export';
import PageContainer from '@/components/PageContainer.vue';

type LifecycleRequest = {
    id: number;
    type: 'export' | 'deletion';
    status: string;
    requested_at: string;
    scheduled_for: string | null;
    expires_at: string | null;
    completed_at: string | null;
};

defineProps<{
    requests: LifecycleRequest[];
    pendingDeletion: LifecycleRequest | null;
    graceDays: number;
    exportDays: number;
    isOwner: boolean;
}>();

const { t, formatDate } = useI18n();

const deletionForm = useForm({ password: '' });

const exports = (requests: LifecycleRequest[]): LifecycleRequest[] =>
    requests.filter((entry) => entry.type === 'export');

const statusLabel = (status: string): string =>
    t(`core::privacy.lifecycle.status.${status}`);

const submitDeletion = (): void => {
    if (!window.confirm(t('core::privacy.lifecycle.deletion.confirm'))) {
        return;
    }

    deletionForm.post(requestDeletion.url(), {
        preserveScroll: true,
        onSuccess: () => deletionForm.reset(),
    });
};
</script>

<template>
    <Head :title="t('core::privacy.lifecycle.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('core::privacy.lifecycle.title')"
            :description="t('core::privacy.lifecycle.description')"
        />

        <section class="grid gap-4" data-test="lifecycle-export">
            <div>
                <h2 class="text-lg font-medium">
                    {{ t('core::privacy.lifecycle.export.title') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('core::privacy.lifecycle.export.description', {
                            days: exportDays,
                        })
                    }}
                </p>
            </div>

            <div>
                <Button
                    variant="outline"
                    data-test="request-export"
                    @click="
                        router.post(
                            requestExport.url(),
                            {},
                            { preserveScroll: true },
                        )
                    "
                >
                    {{ t('core::privacy.lifecycle.export.request') }}
                </Button>
            </div>

            <ul class="grid gap-2">
                <li
                    v-for="entry in exports(requests)"
                    :key="entry.id"
                    class="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm"
                >
                    <span>{{ formatDate(entry.requested_at) }}</span>
                    <Badge variant="secondary">
                        {{ statusLabel(entry.status) }}
                    </Badge>
                    <span
                        v-if="entry.status === 'ready' && entry.expires_at"
                        class="text-muted-foreground"
                    >
                        {{
                            t('core::privacy.lifecycle.export.expires', {
                                date: formatDate(entry.expires_at),
                            })
                        }}
                    </span>
                    <Button
                        v-if="entry.status === 'ready'"
                        as-child
                        size="sm"
                        class="ml-auto"
                    >
                        <a
                            :href="download.url(entry.id)"
                            data-test="download-export"
                        >
                            {{ t('core::privacy.lifecycle.export.download') }}
                        </a>
                    </Button>
                </li>
            </ul>
        </section>

        <section class="grid gap-4" data-test="lifecycle-deletion">
            <div>
                <h2 class="text-lg font-medium">
                    {{ t('core::privacy.lifecycle.deletion.title') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('core::privacy.lifecycle.deletion.description', {
                            days: graceDays,
                        })
                    }}
                </p>
            </div>

            <p
                v-if="!isOwner"
                class="text-sm text-muted-foreground"
                data-test="deletion-owner-only"
            >
                {{ t('core::privacy.lifecycle.deletion.owner_only') }}
            </p>

            <div
                v-else-if="pendingDeletion"
                class="grid gap-3 rounded-lg border border-destructive/40 p-4"
                data-test="deletion-pending"
            >
                <p class="text-sm">
                    {{
                        t('core::privacy.lifecycle.deletion.pending', {
                            date: formatDate(
                                pendingDeletion.scheduled_for ??
                                    pendingDeletion.requested_at,
                            ),
                        })
                    }}
                </p>
                <div>
                    <Button
                        variant="outline"
                        data-test="cancel-deletion"
                        @click="
                            router.delete(cancel.url(), {
                                preserveScroll: true,
                            })
                        "
                    >
                        {{ t('core::privacy.lifecycle.deletion.cancel') }}
                    </Button>
                </div>
            </div>

            <form
                v-else
                class="grid max-w-md gap-3"
                @submit.prevent="submitDeletion"
            >
                <div class="grid gap-2">
                    <Label for="lifecycle-password">
                        {{ t('core::privacy.lifecycle.deletion.password') }}
                    </Label>
                    <Input
                        id="lifecycle-password"
                        v-model="deletionForm.password"
                        type="password"
                        autocomplete="current-password"
                        required
                    />
                    <InputError :message="deletionForm.errors.password" />
                </div>
                <div>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="deletionForm.processing"
                        data-test="request-deletion"
                    >
                        {{ t('core::privacy.lifecycle.deletion.submit') }}
                    </Button>
                </div>
            </form>
        </section>
    </PageContainer>
</template>
