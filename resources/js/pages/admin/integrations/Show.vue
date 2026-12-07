<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from '@/composables/useI18n';

type Token = {
    id: number;
    key_id: string;
    name: string;
    client_key: string;
    scopes: string[];
    ip_allowlist: string[];
    expires_at: string;
    last_used_at: string | null;
    last_used_ip: string | null;
    status: string;
};

type Call = {
    id: number;
    key_id: string;
    method: string;
    route: string;
    status: number;
    error_code: string | null;
    invoice_id: number | null;
    ip: string | null;
    request_id: string;
    duration_ms: number;
    replayed: boolean;
    occurred_at: string;
};

type Grant = {
    id: number;
    tenant_name: string;
    user_name: string;
    user_email: string;
    status: string;
    mode: string;
    scope_ceiling: string[];
    daily_issue_limit: number;
    expires_at: string;
    reason: string;
    revoke_reason: string | null;
    active_tokens: number;
    last_used_at: string | null;
    tokens: Token[];
};

type Revealed = { token: string; key_id: string; expires_at: string };

const props = defineProps<{
    grant: Grant;
    calls: Call[];
    scopes: string[];
    defaults: {
        expires_in_days: number;
        max_expires_in_days: number;
        max_active_tokens: number;
    };
    base_path: string;
    api_enabled: boolean;
}>();

const { t, formatDateTime } = useI18n();

const revealed = ref<Revealed | null>(null);
const copied = ref(false);
const actionPassword = ref('');
const actionReason = ref('');
const actionError = ref('');

const tokenForm = useHttp<
    {
        name: string;
        client_key: string;
        scopes: string[];
        ip_allowlist: string;
        expires_in_days: number;
        password: string;
    },
    Revealed
>({
    name: '',
    client_key: '',
    scopes: props.scopes.filter((scope) =>
        props.grant.scope_ceiling.includes(scope),
    ),
    ip_allowlist: '',
    expires_in_days: props.defaults.expires_in_days,
    password: '',
});

const rotateHttp = useHttp<{ password: string }, Revealed>({ password: '' });

const revokeForm = useForm({ reason: '', password: '' });

async function createToken(): Promise<void> {
    revealed.value = null;
    copied.value = false;

    try {
        revealed.value = await tokenForm.post(
            `/admin/integrations/grants/${props.grant.id}/tokens`,
        );
        tokenForm.reset('name', 'client_key', 'ip_allowlist', 'password');
        router.reload({ only: ['grant', 'calls'] });
    } catch {
        tokenForm.reset('password');
    }
}

async function rotate(token: Token): Promise<void> {
    revealed.value = null;
    copied.value = false;
    actionError.value = '';

    rotateHttp.password = actionPassword.value;

    try {
        revealed.value = await rotateHttp.post(
            `/admin/integrations/tokens/${token.id}/rotate`,
        );
        router.reload({ only: ['grant', 'calls'] });
    } catch {
        actionError.value = Object.values(rotateHttp.errors).join(' ');
    } finally {
        actionPassword.value = '';
    }
}

function revokeToken(token: Token): void {
    actionError.value = '';

    router.post(
        `/admin/integrations/tokens/${token.id}/revoke`,
        { reason: actionReason.value, password: actionPassword.value },
        {
            preserveScroll: true,
            onError: (errors) => {
                actionError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                actionPassword.value = '';
            },
        },
    );
}

function revokeGrant(): void {
    revokeForm.post(`/admin/integrations/grants/${props.grant.id}/revoke`, {
        preserveScroll: true,
        onFinish: () => revokeForm.reset('password'),
    });
}

async function copyToken(): Promise<void> {
    if (revealed.value === null) {
        return;
    }

    try {
        await navigator.clipboard.writeText(revealed.value.token);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

function dismiss(): void {
    revealed.value = null;
    copied.value = false;
}
</script>

<template>
    <Head :title="t('admin.integrations.detail.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ grant.tenant_name }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ grant.user_name }} · {{ grant.user_email }} ·
                    {{ t(`admin.integrations.status.${grant.status}`) }}
                </p>
            </div>
            <Link
                href="/admin/integrations"
                class="text-sm underline underline-offset-4"
            >
                {{ t('admin.integrations.detail.back') }}
            </Link>
        </div>

        <p
            v-if="!api_enabled"
            class="rounded-lg border border-amber-500/50 p-3 text-sm"
        >
            {{ t('admin.integrations.disabled') }}
        </p>

        <section class="rounded-xl border p-4 text-sm">
            <dl class="grid gap-2 sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.scopes') }}
                    </dt>
                    <dd class="font-mono text-xs">
                        {{ grant.scope_ceiling.join(', ') }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.mode') }}
                    </dt>
                    <dd>{{ t(`admin.integrations.mode.${grant.mode}`) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.expires') }}
                    </dt>
                    <dd>{{ formatDateTime(grant.expires_at) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.daily_limit') }}
                    </dt>
                    <dd>{{ grant.daily_issue_limit }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.reason') }}
                    </dt>
                    <dd>{{ grant.reason }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.base_path') }}
                    </dt>
                    <dd class="font-mono text-xs">{{ base_path }}</dd>
                </div>
                <div v-if="grant.revoke_reason">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('admin.integrations.detail.revoke_reason') }}
                    </dt>
                    <dd>{{ grant.revoke_reason }}</dd>
                </div>
            </dl>
        </section>

        <section
            v-if="revealed"
            class="rounded-xl border border-emerald-600/60 p-4 text-sm"
        >
            <h2 class="font-semibold">
                {{ t('admin.integrations.reveal.title') }}
            </h2>
            <p class="mt-1 text-muted-foreground">
                {{ t('admin.integrations.reveal.once') }}
            </p>
            <code
                class="mt-2 block rounded-lg bg-muted p-3 font-mono text-xs break-all"
                >{{ revealed.token }}</code
            >
            <div class="mt-2 flex gap-2">
                <button
                    type="button"
                    class="h-9 rounded-lg border px-3 hover:bg-muted"
                    @click="copyToken"
                >
                    {{
                        copied
                            ? t('admin.integrations.reveal.copied')
                            : t('admin.integrations.reveal.copy')
                    }}
                </button>
                <button
                    type="button"
                    class="h-9 rounded-lg border px-3 hover:bg-muted"
                    @click="dismiss"
                >
                    {{ t('admin.integrations.reveal.dismiss') }}
                </button>
            </div>
        </section>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.tokens.title') }}
            </h2>
            <p
                v-if="grant.tokens.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.integrations.tokens.empty') }}
            </p>
            <ul v-else class="mt-2 space-y-2 text-sm">
                <li
                    v-for="token in grant.tokens"
                    :key="token.id"
                    class="rounded-lg border p-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <p class="font-medium">
                                {{ token.name }}
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >vdl_{{ token.key_id }}</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ token.client_key }} ·
                                {{ token.scopes.join(', ') }} ·
                                {{
                                    t(
                                        `admin.integrations.status.${token.status}`,
                                    )
                                }}
                                · {{ formatDateTime(token.expires_at) }}
                            </p>
                            <p
                                v-if="token.ip_allowlist.length > 0"
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ token.ip_allowlist.join(', ') }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ t('admin.integrations.tokens.last_used') }}:
                                {{
                                    token.last_used_at
                                        ? `${formatDateTime(token.last_used_at)} · ${token.last_used_ip ?? ''}`
                                        : '–'
                                }}
                            </p>
                        </div>
                        <div
                            v-if="token.status === 'active'"
                            class="flex gap-2"
                        >
                            <button
                                type="button"
                                class="h-9 rounded-lg border px-3 hover:bg-muted"
                                @click="rotate(token)"
                            >
                                {{ t('admin.integrations.tokens.rotate') }}
                            </button>
                            <button
                                type="button"
                                class="h-9 rounded-lg border px-3 text-red-600 hover:bg-muted"
                                @click="revokeToken(token)"
                            >
                                {{ t('admin.integrations.tokens.revoke') }}
                            </button>
                        </div>
                    </div>
                </li>
            </ul>

            <div
                v-if="grant.tokens.some((token) => token.status === 'active')"
                class="mt-3 grid gap-2 sm:grid-cols-2"
            >
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.confirm_password') }}
                    </span>
                    <input
                        v-model="actionPassword"
                        type="password"
                        autocomplete="current-password"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.tokens.revoke_reason') }}
                    </span>
                    <input
                        v-model="actionReason"
                        type="text"
                        maxlength="500"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <p
                    v-if="actionError"
                    class="text-sm text-red-600 sm:col-span-2"
                >
                    {{ actionError }}
                </p>
            </div>
        </section>

        <section v-if="grant.status === 'active'" class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.tokens.new') }}
            </h2>
            <form
                class="mt-3 grid gap-3 sm:grid-cols-2"
                @submit.prevent="createToken"
            >
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.tokens.name') }}
                    </span>
                    <input
                        v-model="tokenForm.name"
                        type="text"
                        maxlength="80"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.tokens.client_key') }}
                    </span>
                    <input
                        v-model="tokenForm.client_key"
                        type="text"
                        maxlength="40"
                        class="h-10 rounded-lg border px-3 font-mono"
                    />
                </label>
                <fieldset class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <legend class="text-muted-foreground">
                        {{ t('admin.integrations.new.scopes') }}
                    </legend>
                    <label
                        v-for="scope in grant.scope_ceiling"
                        :key="scope"
                        class="flex items-center gap-2"
                    >
                        <input
                            v-model="tokenForm.scopes"
                            type="checkbox"
                            :value="scope"
                        />
                        <span class="font-mono text-xs">{{ scope }}</span>
                    </label>
                </fieldset>
                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.tokens.allowlist') }}
                    </span>
                    <input
                        v-model="tokenForm.ip_allowlist"
                        type="text"
                        class="h-10 rounded-lg border px-3 font-mono"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.new.expires_in_days') }}
                    </span>
                    <input
                        v-model.number="tokenForm.expires_in_days"
                        type="number"
                        min="1"
                        :max="defaults.max_expires_in_days"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.confirm_password') }}
                    </span>
                    <input
                        v-model="tokenForm.password"
                        type="password"
                        autocomplete="current-password"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <div class="sm:col-span-2">
                    <button
                        type="submit"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="tokenForm.processing"
                    >
                        {{ t('admin.integrations.tokens.create') }}
                    </button>
                    <p
                        v-for="(message, field) in tokenForm.errors"
                        :key="field"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ message }}
                    </p>
                </div>
            </form>
        </section>

        <section v-if="grant.status === 'active'" class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.revoke.title') }}
            </h2>
            <form
                class="mt-3 flex flex-wrap items-end gap-2"
                @submit.prevent="revokeGrant"
            >
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.tokens.revoke_reason') }}
                    </span>
                    <input
                        v-model="revokeForm.reason"
                        type="text"
                        maxlength="500"
                        class="h-10 w-72 rounded-lg border px-3"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">
                        {{ t('admin.integrations.confirm_password') }}
                    </span>
                    <input
                        v-model="revokeForm.password"
                        type="password"
                        autocomplete="current-password"
                        class="h-10 rounded-lg border px-3"
                    />
                </label>
                <button
                    type="submit"
                    class="h-10 rounded-lg border px-4 text-sm font-medium text-red-600 hover:bg-muted disabled:opacity-50"
                    :disabled="revokeForm.processing"
                >
                    {{ t('admin.integrations.revoke.submit') }}
                </button>
                <p
                    v-for="(message, field) in revokeForm.errors"
                    :key="field"
                    class="w-full text-sm text-red-600"
                >
                    {{ message }}
                </p>
            </form>
        </section>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-semibold">
                {{ t('admin.integrations.calls.title') }}
            </h2>
            <p
                v-if="calls.length === 0"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('admin.integrations.calls.empty') }}
            </p>
            <div v-else class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-muted-foreground">
                        <tr>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.calls.time') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.calls.request') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.calls.status') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.calls.invoice') }}
                            </th>
                            <th class="py-1 pr-3">
                                {{ t('admin.integrations.calls.ip') }}
                            </th>
                            <th class="py-1">
                                {{ t('admin.integrations.calls.request_id') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="call in calls"
                            :key="call.id"
                            class="border-t"
                        >
                            <td class="py-1 pr-3">
                                {{ formatDateTime(call.occurred_at) }}
                            </td>
                            <td class="py-1 pr-3 font-mono">
                                {{ call.method }} {{ call.route }}
                            </td>
                            <td class="py-1 pr-3">
                                {{ call.status
                                }}<span v-if="call.error_code">
                                    · {{ call.error_code }}</span
                                ><span v-if="call.replayed"> · ↺</span>
                            </td>
                            <td class="py-1 pr-3">
                                {{ call.invoice_id ?? '–' }}
                            </td>
                            <td class="py-1 pr-3 font-mono">
                                {{ call.ip ?? '–' }}
                            </td>
                            <td class="py-1 font-mono">
                                {{ call.request_id }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
