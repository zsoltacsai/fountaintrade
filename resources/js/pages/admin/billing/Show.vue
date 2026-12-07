<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useBillingLabels } from '@/composables/useBillingLabels';
import { useI18n } from '@/composables/useI18n';
import {
    cancel as cancelRoute,
    grant as grantRoute,
    index as billingIndex,
    reactivate as reactivateRoute,
    suspend as suspendRoute,
} from '@/routes/admin/billing';

type SubscriptionRow = {
    public_id: string;
    status: string;
    billing_mode: string;
    plan: string;
    comped_until: string | null;
    canceled_at: string | null;
    trial_ends_at: string | null;
    grace_ends_at: string | null;
    read_only_since: string | null;
};

type EventRow = {
    id: number;
    event: string;
    from_status: string | null;
    to_status: string;
    billing_mode: string;
    plan_slug: string;
    source: string;
    note: string | null;
    occurred_at: string;
};

const props = defineProps<{
    tenant: {
        id: number;
        name: string;
        slug: string;
        plan: string | null;
        plan_name: string | null;
        addons: string[];
    };
    subscription: SubscriptionRow | null;
    drift: {
        expected_plan: string;
        expected_addons: string[];
        actual_plan: string | null;
        actual_addons: string[];
    } | null;
    events: EventRow[];
    plans: { slug: string; name: string; is_public: boolean }[];
    enforcement: boolean;
}>();

const { statusLabel, modeLabel, eventLabel } = useBillingLabels();
const { t, formatDate, formatDateTime } = useI18n();

const grantForm = useForm({
    plan:
        props.plans.find((plan) => !plan.is_public)?.slug ??
        props.plans[0]?.slug ??
        '',
    comped_until: '',
    reason: '',
});
const cancelForm = useForm({ reason: '' });
const suspendForm = useForm({ reason: '' });
const reactivateForm = useForm({ reason: '' });

const subscriptionError = computed(() => {
    const errors = {
        ...grantForm.errors,
        ...cancelForm.errors,
        ...suspendForm.errors,
        ...reactivateForm.errors,
    } as Record<string, string | undefined>;

    return errors.subscription ?? errors.plan ?? null;
});

function grant(): void {
    grantForm.post(grantRoute.url(props.tenant.id), {
        preserveScroll: true,
        onSuccess: () => grantForm.reset('reason', 'comped_until'),
    });
}

function cancel(): void {
    cancelForm.post(cancelRoute.url(props.tenant.id), {
        preserveScroll: true,
        onSuccess: () => cancelForm.reset('reason'),
    });
}

function suspend(): void {
    suspendForm.post(suspendRoute.url(props.tenant.id), {
        preserveScroll: true,
        onSuccess: () => suspendForm.reset('reason'),
    });
}

function reactivate(): void {
    reactivateForm.post(reactivateRoute.url(props.tenant.id), {
        preserveScroll: true,
        onSuccess: () => reactivateForm.reset('reason'),
    });
}

const cancelable = computed(
    () =>
        props.subscription !== null &&
        ['active', 'trialing', 'past_due', 'suspended'].includes(
            props.subscription.status,
        ),
);
</script>

<template>
    <Head :title="tenant.name" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ tenant.name }}
                </h1>
                <p class="mt-1 font-mono text-xs text-muted-foreground">
                    {{ tenant.slug }}
                </p>
            </div>
            <Link
                :href="billingIndex.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('admin.tenants.back') }}
            </Link>
        </div>

        <p
            v-if="subscriptionError !== null"
            class="rounded-lg border border-red-300 p-3 text-sm text-red-700"
            role="alert"
        >
            {{ subscriptionError }}
        </p>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.subscription') }}
                </h2>
                <dl
                    v-if="subscription !== null"
                    class="mt-3 grid gap-2 text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.status') }}
                        </dt>
                        <dd>
                            {{ statusLabel(subscription.status) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.mode') }}
                        </dt>
                        <dd>{{ modeLabel(subscription.billing_mode) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.admin.columns.plan') }}
                        </dt>
                        <dd class="font-mono">{{ subscription.plan }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.comped_until') }}
                        </dt>
                        <dd>
                            {{
                                subscription.comped_until
                                    ? formatDate(subscription.comped_until)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div v-if="subscription.trial_ends_at">
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.trial_ends_at') }}
                        </dt>
                        <dd>{{ formatDate(subscription.trial_ends_at) }}</dd>
                    </div>
                    <div v-if="subscription.grace_ends_at">
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.grace_ends_at') }}
                        </dt>
                        <dd>{{ formatDate(subscription.grace_ends_at) }}</dd>
                    </div>
                    <div v-if="subscription.read_only_since">
                        <dt class="text-muted-foreground">
                            {{ t('billing::billing.overview.read_only_since') }}
                        </dt>
                        <dd>{{ formatDate(subscription.read_only_since) }}</dd>
                    </div>
                </dl>
                <p v-else class="mt-3 text-sm text-muted-foreground">
                    {{ t('billing::billing.status.none') }}
                </p>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.drift.title') }}
                </h2>
                <p
                    v-if="drift === null"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ t('billing::billing.admin.drift.none') }}
                </p>
                <div v-else class="mt-3 text-sm" role="status">
                    <p class="text-amber-700">
                        {{ t('billing::billing.admin.drift.description') }}
                    </p>
                    <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                        <div>
                            <dt class="text-muted-foreground">
                                {{ t('billing::billing.admin.drift.expected') }}
                            </dt>
                            <dd class="font-mono">
                                {{ drift.expected_plan }}
                                <span v-if="drift.expected_addons.length > 0">
                                    + {{ drift.expected_addons.join(', ') }}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                {{ t('billing::billing.admin.drift.actual') }}
                            </dt>
                            <dd class="font-mono">
                                {{ drift.actual_plan ?? '—' }}
                                <span v-if="drift.actual_addons.length > 0">
                                    + {{ drift.actual_addons.join(', ') }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.grant.title') }}
                </h2>
                <form class="mt-3 flex flex-col gap-3" @submit.prevent="grant">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.grant.plan') }}
                        </span>
                        <select
                            v-model="grantForm.plan"
                            class="h-10 rounded-lg border px-3"
                        >
                            <option
                                v-for="plan in plans"
                                :key="plan.slug"
                                :value="plan.slug"
                            >
                                {{ plan.name }} ({{ plan.slug }})
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.grant.until') }}
                        </span>
                        <input
                            v-model="grantForm.comped_until"
                            type="date"
                            class="h-10 rounded-lg border px-3"
                        />
                        <span
                            v-if="grantForm.errors.comped_until"
                            class="text-sm text-red-600"
                        >
                            {{ grantForm.errors.comped_until }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.reason') }}
                        </span>
                        <textarea
                            v-model="grantForm.reason"
                            rows="2"
                            maxlength="500"
                            class="rounded-lg border px-3 py-2"
                        />
                        <span
                            v-if="grantForm.errors.reason"
                            class="text-sm text-red-600"
                        >
                            {{ grantForm.errors.reason }}
                        </span>
                    </label>
                    <div>
                        <button
                            type="submit"
                            class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                            :disabled="grantForm.processing"
                        >
                            {{ t('billing::billing.admin.grant.submit') }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.cancel.title') }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ t('billing::billing.admin.cancel.description') }}
                </p>
                <form class="mt-3 flex flex-col gap-3" @submit.prevent="cancel">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.reason') }}
                        </span>
                        <textarea
                            v-model="cancelForm.reason"
                            rows="2"
                            maxlength="500"
                            class="rounded-lg border px-3 py-2"
                        />
                        <span
                            v-if="cancelForm.errors.reason"
                            class="text-sm text-red-600"
                        >
                            {{ cancelForm.errors.reason }}
                        </span>
                    </label>
                    <div>
                        <button
                            type="submit"
                            class="h-10 rounded-lg border px-4 text-sm font-medium disabled:opacity-50"
                            :disabled="cancelForm.processing || !cancelable"
                        >
                            {{ t('billing::billing.admin.cancel.submit') }}
                        </button>
                    </div>
                </form>
            </section>

            <section v-if="enforcement" class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.suspend.title') }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ t('billing::billing.admin.suspend.description') }}
                </p>
                <form
                    class="mt-3 flex flex-col gap-3"
                    @submit.prevent="suspend"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.reason') }}
                        </span>
                        <textarea
                            v-model="suspendForm.reason"
                            rows="2"
                            maxlength="500"
                            class="rounded-lg border px-3 py-2"
                        />
                        <span
                            v-if="suspendForm.errors.reason"
                            class="text-sm text-red-600"
                        >
                            {{ suspendForm.errors.reason }}
                        </span>
                    </label>
                    <div>
                        <button
                            type="submit"
                            class="h-10 rounded-lg border px-4 text-sm font-medium disabled:opacity-50"
                            :disabled="
                                suspendForm.processing ||
                                subscription === null ||
                                !['active', 'trialing', 'past_due'].includes(
                                    subscription.status,
                                )
                            "
                        >
                            {{ t('billing::billing.admin.suspend.submit') }}
                        </button>
                    </div>
                </form>
            </section>

            <section v-if="enforcement" class="rounded-xl border p-4">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.reactivate.title') }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ t('billing::billing.admin.reactivate.description') }}
                </p>
                <form
                    class="mt-3 flex flex-col gap-3"
                    @submit.prevent="reactivate"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('billing::billing.admin.reason') }}
                        </span>
                        <textarea
                            v-model="reactivateForm.reason"
                            rows="2"
                            maxlength="500"
                            class="rounded-lg border px-3 py-2"
                        />
                        <span
                            v-if="reactivateForm.errors.reason"
                            class="text-sm text-red-600"
                        >
                            {{ reactivateForm.errors.reason }}
                        </span>
                    </label>
                    <div>
                        <button
                            type="submit"
                            class="h-10 rounded-lg border px-4 text-sm font-medium disabled:opacity-50"
                            :disabled="
                                reactivateForm.processing ||
                                subscription === null ||
                                subscription.status !== 'suspended'
                            "
                        >
                            {{ t('billing::billing.admin.reactivate.submit') }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="rounded-xl border p-4 lg:col-span-2">
                <h2 class="text-sm font-semibold">
                    {{ t('billing::billing.admin.timeline.title') }}
                </h2>
                <ol class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="event in events"
                        :key="event.id"
                        class="rounded-lg border p-3"
                    >
                        <p class="font-medium">
                            {{ eventLabel(event.event) }}
                            <span
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ event.plan_slug }}
                            </span>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDateTime(event.occurred_at) }} ·
                            {{ event.source }}
                        </p>
                        <p v-if="event.note" class="mt-1">{{ event.note }}</p>
                    </li>
                    <li
                        v-if="events.length === 0"
                        class="text-muted-foreground"
                    >
                        {{ t('billing::billing.admin.timeline.empty') }}
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
