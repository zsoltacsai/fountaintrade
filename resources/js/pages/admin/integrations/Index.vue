<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from '@/composables/useI18n';

type Grant = {
    id: number;
    tenant_name: string;
    user_name: string;
    user_email: string;
    status: string;
    mode: string;
    scope_ceiling: string[];
    expires_at: string;
    active_tokens: number;
    last_used_at: string | null;
};

type Candidate = {
    user_id: number;
    user_name: string;
    user_email: string;
    tenant_id: number;
    tenant_name: string;
    problems: string[];
    eligible: boolean;
};

const props = defineProps<{
    grants: Grant[];
    candidates: Candidate[];
    filters: { email: string };
    scopes: string[];
    defaults: {
        mode: string;
        scopes: string[];
        expires_in_days: number;
        daily_issue_limit: number;
        max_expires_in_days: number;
    };
    api_enabled: boolean;
}>();

const { t, formatDateTime } = useI18n();

const email = ref(props.filters.email);
const selected = ref<Candidate | null>(null);

const form = useForm({
    user_id: 0,
    tenant_id: 0,
    mode: props.defaults.mode,
    confirm_live: false,
    scopes: [...props.defaults.scopes],
    expires_in_days: props.defaults.expires_in_days,
    daily_issue_limit: props.defaults.daily_issue_limit,
    reason: '',
    password: '',
});

function search(): void {
    selected.value = null;
    router.get(
        '/admin/integrations',
        { email: email.value },
        { preserveState: true, replace: true },
    );
}

function choose(candidate: Candidate): void {
    selected.value = candidate;
    form.user_id = candidate.user_id;
    form.tenant_id = candidate.tenant_id;
}

function submit(): void {
    form.post('/admin/integrations/grants', {
        preserveScroll: true,
        onFinish: () => form.reset('password'),
    });
}

function problemLabel(code: string): string {
    return code.startsWith('missing_permission:')
        ? t('admin.integrations.problem.missing_permission', {
              permission: code.slice('missing_permission:'.length),
          })
        : t(`admin.integrations.problem.${code}`);
}
</script>

<template>
    <Head :title="t('admin.integrations.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('admin.integrations.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.integrations.description') }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.integrations.back') }}
            </Link>
        </div>

        <p
            v-if="!api_enabled"
            class="rounded-lg border border-amber-500/50 p-3 text-sm"
        >
            {{ t('admin.integrations.disabled') }}
        </p>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.new.title') }}
            </h2>
            <form
                class="mt-3 flex flex-wrap items-end gap-2"
                @submit.prevent="search"
            >
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.new.email') }}
                    </span>
                    <input
                        v-model="email"
                        type="email"
                        class="h-10 w-72 rounded-lg border px-3"
                        autocomplete="off"
                        required
                    />
                </label>
                <button
                    type="submit"
                    class="h-10 rounded-lg border px-4 text-sm font-medium hover:bg-muted"
                >
                    {{ t('admin.integrations.new.search') }}
                </button>
            </form>

            <p
                v-if="filters.email && candidates.length === 0"
                class="mt-3 text-sm text-muted-foreground"
            >
                {{ t('admin.integrations.new.none') }}
            </p>

            <ul v-if="candidates.length > 0" class="mt-3 space-y-2 text-sm">
                <li
                    v-for="candidate in candidates"
                    :key="`${candidate.user_id}-${candidate.tenant_id}`"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                >
                    <div>
                        <p class="font-medium">{{ candidate.tenant_name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ candidate.user_name }} ·
                            {{ candidate.user_email }}
                        </p>
                        <p
                            v-for="problem in candidate.problems"
                            :key="problem"
                            class="text-xs text-red-600"
                        >
                            {{ problemLabel(problem) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="h-9 rounded-lg border px-3 text-sm hover:bg-muted disabled:opacity-50"
                        :disabled="!candidate.eligible"
                        @click="choose(candidate)"
                    >
                        {{ t('admin.integrations.new.choose') }}
                    </button>
                </li>
            </ul>

            <form
                v-if="selected"
                class="mt-4 grid gap-3 sm:grid-cols-2"
                @submit.prevent="submit"
            >
                <p class="text-sm sm:col-span-2">
                    {{ selected.tenant_name }} · {{ selected.user_email }}
                </p>

                <fieldset class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <legend class="text-muted-foreground">
                        {{ t('admin.integrations.new.mode') }}
                    </legend>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.mode"
                            type="radio"
                            value="sandbox"
                        />
                        <span>{{ t('admin.integrations.mode.sandbox') }}</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input v-model="form.mode" type="radio" value="live" />
                        <span>{{ t('admin.integrations.mode.live') }}</span>
                    </label>
                    <label
                        v-if="form.mode === 'live'"
                        class="mt-1 flex items-center gap-2 text-red-600"
                    >
                        <input v-model="form.confirm_live" type="checkbox" />
                        <span>{{
                            t('admin.integrations.new.confirm_live')
                        }}</span>
                    </label>
                </fieldset>

                <fieldset class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <legend class="text-muted-foreground">
                        {{ t('admin.integrations.new.scopes') }}
                    </legend>
                    <label
                        v-for="scope in scopes"
                        :key="scope"
                        class="flex items-center gap-2"
                    >
                        <input
                            v-model="form.scopes"
                            type="checkbox"
                            :value="scope"
                        />
                        <span class="font-mono text-xs">{{ scope }}</span>
                    </label>
                </fieldset>

                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.new.expires_in_days') }}
                    </span>
                    <input
                        v-model.number="form.expires_in_days"
                        type="number"
                        min="1"
                        :max="defaults.max_expires_in_days"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.new.daily_limit') }}
                    </span>
                    <input
                        v-model.number="form.daily_issue_limit"
                        type="number"
                        min="1"
                        max="10000"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.new.reason') }}
                    </span>
                    <input
                        v-model="form.reason"
                        type="text"
                        maxlength="500"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.confirm_password') }}
                    </span>
                    <input
                        v-model="form.password"
                        type="password"
                        autocomplete="current-password"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>

                <div class="sm:col-span-2">
                    <button
                        type="submit"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{ t('admin.integrations.new.create') }}
                    </button>
                    <p
                        v-for="(message, field) in form.errors"
                        :key="field"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ message }}
                    </p>
                </div>
            </form>
        </section>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.grants.title') }}
            </h2>
            <p
                v-if="grants.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.integrations.grants.empty') }}
            </p>
            <div v-else class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.tenant') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.user') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.status') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.mode') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.expires') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.grants.tokens') }}
                            </th>
                            <th class="py-1">
                                {{ t('admin.integrations.grants.last_used') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="grant in grants"
                            :key="grant.id"
                            class="border-t"
                        >
                            <td class="py-2 pr-3">
                                <Link
                                    :href="`/admin/integrations/grants/${grant.id}`"
                                    class="underline underline-offset-4"
                                >
                                    {{ grant.tenant_name }}
                                </Link>
                            </td>
                            <td class="py-2 pr-3">{{ grant.user_email }}</td>
                            <td class="py-2 pr-3">
                                {{
                                    t(
                                        `admin.integrations.status.${grant.status}`,
                                    )
                                }}
                            </td>
                            <td class="py-2 pr-3">
                                {{ t(`admin.integrations.mode.${grant.mode}`) }}
                            </td>
                            <td class="py-2 pr-3">
                                {{ formatDateTime(grant.expires_at) }}
                            </td>
                            <td class="py-2 pr-3">{{ grant.active_tokens }}</td>
                            <td class="py-2">
                                {{
                                    grant.last_used_at
                                        ? formatDateTime(grant.last_used_at)
                                        : '–'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
