<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';

const props = defineProps<{
    connection: {
        id: number;
        connector: string;
        name: string;
        status: string;
        mode: string;
        base_url: string;
        store_name: string | null;
        store_currency: string | null;
        fingerprint: string | null;
        last_verified_at: string | null;
        paused_reason: string | null;
        reported_url: string | null;
        prices_include_tax: boolean | null;
        platform_version: string | null;
        credentials_recorded_at: string | null;
        has_credentials: boolean;
        revoked_at: string | null;
    };
    credential_fields: string[];
    can_manage: boolean;
    can_pause: boolean;
    pause_reasons: string[];
    revoke_reasons: string[];
}>();

const { t } = useI18n();
const { isActive } = useFeatures();

const base = computed(() => `/app/channels/connections/${props.connection.id}`);
const status = computed(() => props.connection.status);
const canPair = computed(() =>
    ['pending', 'paired', 'auth_failed'].includes(status.value),
);
const canVerify = computed(() =>
    ['paired', 'active', 'degraded'].includes(status.value),
);
const canConfirm = computed(
    () =>
        status.value === 'paired' && props.connection.last_verified_at !== null,
);

const pairForm = useForm({
    credentials: Object.fromEntries(
        props.credential_fields.map((field) => [field, '']),
    ) as Record<string, string>,
});
const pauseForm = useForm({ reason: props.pause_reasons[0] ?? 'manual' });
const revokeForm = useForm({ reason: props.revoke_reasons[0] ?? 'other' });

const pair = () =>
    pairForm.post(`${base.value}/pair`, {
        onSuccess: () => pairForm.reset(),
    });
const act = (action: string) => router.post(`${base.value}/${action}`);
</script>

<template>
    <Head :title="connection.name" />

    <PageContainer width="3xl">
        <Heading
            :title="connection.name"
            :description="
                t(`channels::channels.connections.status.${connection.status}`)
            "
        />

        <dl
            class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm"
            data-test="connection-details"
        >
            <dt class="text-muted-foreground">
                {{ t('channels::channels.connections.columns.connector') }}
            </dt>
            <dd>{{ connection.connector }}</dd>
            <dt class="text-muted-foreground">
                {{ t('channels::channels.connections.columns.mode') }}
            </dt>
            <dd>
                {{
                    t(`channels::channels.connections.mode.${connection.mode}`)
                }}
            </dd>
            <dt class="text-muted-foreground">
                {{ t('channels::channels.connections.create.base_url') }}
            </dt>
            <dd>{{ connection.base_url }}</dd>
            <template v-if="connection.store_name">
                <dt class="text-muted-foreground">
                    {{ t('channels::channels.connections.show.store') }}
                </dt>
                <dd>{{ connection.store_name }}</dd>
            </template>
            <template v-if="connection.reported_url">
                <dt class="text-muted-foreground">
                    {{ t('channels::channels.connections.show.reported_url') }}
                </dt>
                <dd>{{ connection.reported_url }}</dd>
            </template>
            <template v-if="connection.store_currency">
                <dt class="text-muted-foreground">
                    {{ t('channels::channels.connections.show.currency') }}
                </dt>
                <dd>{{ connection.store_currency }}</dd>
            </template>
            <template v-if="connection.platform_version">
                <dt class="text-muted-foreground">
                    {{
                        t(
                            'channels::channels.connections.show.platform_version',
                        )
                    }}
                </dt>
                <dd>{{ connection.platform_version }}</dd>
            </template>
            <template v-if="connection.fingerprint">
                <dt class="text-muted-foreground">
                    {{ t('channels::channels.connections.show.fingerprint') }}
                </dt>
                <dd data-test="fingerprint">{{ connection.fingerprint }}</dd>
            </template>
            <dt class="text-muted-foreground">
                {{ t('channels::channels.connections.show.last_verified') }}
            </dt>
            <dd>
                {{
                    connection.last_verified_at ??
                    t('channels::channels.connections.show.never')
                }}
            </dd>
        </dl>

        <template v-if="can_manage && canPair">
            <form
                class="flex flex-col gap-4 rounded-md border p-4"
                @submit.prevent="pair"
            >
                <h2 class="font-medium">
                    {{ t('channels::channels.connections.pair.title') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('channels::channels.connections.pair.hint') }}
                </p>
                <div
                    v-for="field in credential_fields"
                    :key="field"
                    class="grid gap-2"
                >
                    <Label :for="`cred-${field}`">{{
                        t(`channels::channels.credentials.${field}`)
                    }}</Label>
                    <Input
                        :id="`cred-${field}`"
                        v-model="pairForm.credentials[field]"
                        type="password"
                        autocomplete="off"
                        required
                    />
                </div>
                <p
                    v-if="pairForm.hasErrors"
                    class="text-sm text-destructive"
                    data-test="pair-error"
                >
                    {{ Object.values(pairForm.errors)[0] }}
                </p>
                <div>
                    <Button type="submit" :disabled="pairForm.processing">
                        {{ t('channels::channels.connections.pair.submit') }}
                    </Button>
                </div>
            </form>
        </template>

        <div
            v-if="can_manage && canVerify"
            class="flex flex-col gap-2 rounded-md border p-4"
        >
            <h2 class="font-medium">
                {{ t('channels::channels.connections.verify.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('channels::channels.connections.verify.hint') }}
            </p>
            <div>
                <Button
                    variant="outline"
                    data-test="verify"
                    @click="act('verify')"
                >
                    {{ t('channels::channels.connections.verify.submit') }}
                </Button>
            </div>
        </div>

        <div
            v-if="can_manage && canConfirm"
            class="flex flex-col gap-2 rounded-md border p-4"
        >
            <h2 class="font-medium">
                {{ t('channels::channels.connections.confirm.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('channels::channels.connections.confirm.hint') }}
            </p>
            <div>
                <Button data-test="confirm" @click="act('confirm')">
                    {{ t('channels::channels.connections.confirm.submit') }}
                </Button>
            </div>
        </div>

        <form
            v-if="can_pause && ['active', 'degraded'].includes(status)"
            class="flex flex-col gap-2 rounded-md border p-4"
            @submit.prevent="pauseForm.post(`${base}/pause`)"
        >
            <h2 class="font-medium">
                {{ t('channels::channels.connections.pause.title') }}
            </h2>
            <select
                v-model="pauseForm.reason"
                class="h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option
                    v-for="reason in pause_reasons"
                    :key="reason"
                    :value="reason"
                >
                    {{ t(`channels::channels.connections.reasons.${reason}`) }}
                </option>
            </select>
            <div>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="pauseForm.processing"
                >
                    {{ t('channels::channels.connections.pause.submit') }}
                </Button>
            </div>
        </form>

        <div v-if="can_pause && status === 'paused'">
            <Button variant="outline" data-test="resume" @click="act('resume')">
                {{ t('channels::channels.connections.resume.submit') }}
            </Button>
        </div>

        <form
            v-if="can_manage && status !== 'revoked'"
            class="flex flex-col gap-2 rounded-md border border-destructive/40 p-4"
            @submit.prevent="revokeForm.post(`${base}/revoke`)"
        >
            <h2 class="font-medium">
                {{ t('channels::channels.connections.revoke.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('channels::channels.connections.revoke.warning') }}
            </p>
            <select
                v-model="revokeForm.reason"
                class="h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option
                    v-for="reason in revoke_reasons"
                    :key="reason"
                    :value="reason"
                >
                    {{ t(`channels::channels.connections.reasons.${reason}`) }}
                </option>
            </select>
            <div>
                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="revokeForm.processing"
                >
                    {{ t('channels::channels.connections.revoke.submit') }}
                </Button>
            </div>
        </form>

        <div
            v-if="['paired', 'active', 'degraded', 'paused'].includes(status)"
            class="flex gap-4 text-sm"
        >
            <Link
                :href="`${base}/links`"
                class="underline"
                data-test="open-links"
            >
                {{ t('channels::channels.links.title') }}
            </Link>
            <Link :href="`${base}/wizard`" class="underline">
                {{ t('channels::channels.links.wizard') }}
            </Link>
            <Link
                :href="`${base}/outbound`"
                class="underline"
                data-test="open-outbound"
            >
                {{ t('channels::channels.outbound.title') }}
            </Link>
            <Link
                v-if="isActive('channels.product-publish')"
                :href="`${base}/publish/rules`"
                data-test="open-publish"
            >
                {{ t('channels::channels.publish.open') }}
            </Link>
            <Link
                :href="`${base}/sync`"
                class="underline"
                data-test="open-sync"
            >
                {{ t('channels::channels.sync.title') }}
            </Link>
        </div>

        <Link href="/app/channels/connections" class="text-sm underline">
            {{ t('channels::channels.connections.back') }}
        </Link>
    </PageContainer>
</template>
