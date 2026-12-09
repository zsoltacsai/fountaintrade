<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { sample } from '@/routes/import';
import { index as migrationIndex } from '@/routes/import/migration';
import { show as showRun, store as storeRun } from '@/routes/import/runs';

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

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('import::import.title')"
            :description="t('import::import.description')"
        />

        <p v-if="targets.length > 0" class="text-sm">
            <Link :href="migrationIndex.url()" class="underline">
                {{ t('import::import.migration.link') }}
            </Link>
        </p>

        <p
            v-if="targets.length === 0"
            class="rounded-lg border border-border p-4 text-sm text-muted-foreground"
        >
            {{ t('import::import.no_targets') }}
        </p>

        <form
            v-else-if="canRun"
            id="import-upload-form"
            class="grid gap-4 rounded-lg border border-border p-4"
            @submit.prevent="submit"
        >
            <h2 class="text-base font-semibold">
                {{ t('import::import.upload.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('import::import.upload.privacy') }}
            </p>

            <div class="grid gap-2">
                <Label for="import-target">{{
                    t('import::import.upload.target')
                }}</Label>
                <select
                    id="import-target"
                    v-model="form.target"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="target in targets"
                        :key="target.key"
                        :value="target.key"
                    >
                        {{ target.label }}
                    </option>
                </select>
                <InputError :message="form.errors.target" />
            </div>

            <div v-if="profileOptions.length > 0" class="grid gap-2">
                <Label for="import-profile">{{
                    t('import::import.upload.profile')
                }}</Label>
                <select
                    id="import-profile"
                    v-model="form.profile"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">
                        {{ t('import::import.upload.profile_auto') }}
                    </option>
                    <option
                        v-for="item in profileOptions"
                        :key="item.key"
                        :value="item.key"
                    >
                        {{ item.name }}
                    </option>
                </select>
                <InputError :message="form.errors.profile" />
            </div>

            <div class="grid gap-2">
                <Label for="import-file">{{
                    t('import::import.upload.file')
                }}</Label>
                <input
                    id="import-file"
                    type="file"
                    accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                    class="text-sm"
                    @change="onFile"
                />
                <p class="text-xs text-muted-foreground">
                    {{
                        t('import::import.upload.limits', {
                            size: formatNumber(limits.max_file_mb),
                            rows: formatNumber(limits.max_rows),
                        })
                    }}
                </p>
                <InputError :message="form.errors.file" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="form.processing || !form.file">
                    <Spinner v-if="form.processing" />
                    {{ t('import::import.upload.submit') }}
                </Button>
                <a
                    v-if="selectedTarget"
                    :href="sample.url(selectedTarget.key)"
                    class="text-sm underline"
                >
                    {{ t('import::import.upload.sample') }}
                </a>
            </div>

            <div v-if="selectedTarget" class="text-sm">
                <p class="font-medium">
                    {{ t('import::import.upload.fields') }}
                </p>
                <ul class="mt-1 flex flex-wrap gap-2">
                    <li v-for="field in selectedTarget.fields" :key="field.key">
                        <Badge variant="outline">
                            {{ field.label }}
                            <span v-if="field.required"> *</span>
                            <span v-if="field.is_key">
                                ({{ t('import::import.upload.key') }})</span
                            >
                        </Badge>
                    </li>
                </ul>
            </div>
        </form>

        <section class="grid gap-3">
            <h2 class="text-base font-semibold">
                {{ t('import::import.runs.title') }}
            </h2>

            <p v-if="runs.length === 0" class="text-sm text-muted-foreground">
                {{ t('import::import.runs.empty') }}
            </p>

            <div v-else class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">
                        {{ t('import::import.runs.title') }}
                    </caption>
                    <thead class="bg-muted/50">
                        <tr>
                            <th scope="col" class="p-3">
                                {{ t('import::import.runs.file') }}
                            </th>
                            <th scope="col" class="p-3">
                                {{ t('import::import.runs.target') }}
                            </th>
                            <th scope="col" class="p-3">
                                {{ t('import::import.runs.status') }}
                            </th>
                            <th scope="col" class="p-3">
                                {{ t('import::import.runs.rows') }}
                            </th>
                            <th scope="col" class="p-3">
                                {{ t('import::import.runs.date') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="run in runs"
                            :key="run.id"
                            class="border-t border-border"
                        >
                            <td class="p-3">
                                <Link
                                    :href="showRun.url(run.id)"
                                    class="underline"
                                >
                                    {{ run.original_name }}
                                </Link>
                            </td>
                            <td class="p-3">{{ run.target_label }}</td>
                            <td class="p-3">
                                <Badge variant="secondary">{{
                                    t(`import::import.status.${run.status}`)
                                }}</Badge>
                            </td>
                            <td class="p-3">
                                {{ formatNumber(run.rows.total) }}
                            </td>
                            <td class="p-3">
                                {{
                                    run.created_at
                                        ? formatDateTime(run.created_at)
                                        : ''
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
