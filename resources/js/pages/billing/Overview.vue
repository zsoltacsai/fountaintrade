<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { useBillingLabels } from '@/composables/useBillingLabels';
import { useI18n } from '@/composables/useI18n';
import { plans as plansRoute, redeem as redeemRoute } from '@/routes/billing';
import {
    destroy as cancellationDestroy,
    store as cancellationStore,
} from '@/routes/billing/cancellation';
import { index as invoicesIndex } from '@/routes/billing/invoices';
import { store as portalStore } from '@/routes/billing/portal';
import { show as referralsShow } from '@/routes/billing/referrals';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

type SubscriptionView = {
    status: string;
    billing_mode: string;
    plan_name_hu: string;
    plan_name_en: string;
    comped_until: string | null;
    canceled_at: string | null;
    trial_ends_at?: string | null;
    grace_ends_at?: string | null;
    read_only_since?: string | null;
};

const props = defineProps<{
    subscription: SubscriptionView | null;
    can_redeem: boolean;
    invoices_enabled: boolean;
    referrals_enabled: boolean;
    can_change_plan: boolean;
    can_portal: boolean;
    checkout_return: boolean;
    price_change: {
        old: string;
        new: string;
        effective_at: string;
    } | null;
    cancellation: {
        scheduled: boolean;
        effective_at: string | null;
        can_cancel: boolean;
        can_withdraw: boolean;
    };
}>();

const redeemForm = useForm({ code: '' });
const cancellationForm = useForm({});
const portalForm = useForm({});
const confirmingCancel = ref(false);

const cancellationError = computed(
    () =>
        (cancellationForm.errors as Record<string, string | undefined>)
            .cancellation,
);
const portalError = computed(
    () => (portalForm.errors as Record<string, string | undefined>).portal,
);

function cancelAtPeriodEnd(): void {
    cancellationForm.post(cancellationStore.url(), {
        preserveScroll: true,
        onSuccess: () => (confirmingCancel.value = false),
    });
}

function withdrawCancellation(): void {
    cancellationForm.delete(cancellationDestroy.url(), {
        preserveScroll: true,
    });
}

function openPortal(): void {
    portalForm.post(portalStore.url());
}

function redeem(): void {
    redeemForm.post(redeemRoute.url(), {
        preserveScroll: true,
        onSuccess: () => redeemForm.reset(),
    });
}

const { t, locale, formatDate } = useI18n();
const { statusLabel, modeLabel } = useBillingLabels();

const planName = computed(() =>
    props.subscription === null
        ? ''
        : locale.value === 'hu'
          ? props.subscription.plan_name_hu
          : props.subscription.plan_name_en,
);
</script>

<template>
    <Head :title="t('billing::billing.overview.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('billing::billing.overview.title')"
            :description="t('billing::billing.overview.description')"
        />

        <PageSection v-if="subscription === null" class="text-sm" role="status">
            <p class="font-medium">
                {{ t('billing::billing.overview.none_title') }}
            </p>
            <p class="mt-1 text-muted-foreground">
                {{ t('billing::billing.overview.none_description') }}
            </p>
        </PageSection>

        <PageSection v-else>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('billing::billing.overview.plan') }}
                    </dt>
                    <dd class="font-medium">{{ planName }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('billing::billing.overview.status') }}
                    </dt>
                    <dd>
                        <span class="rounded-full border px-2 py-0.5 text-xs">
                            {{ statusLabel(subscription.status) }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('billing::billing.overview.mode') }}
                    </dt>
                    <dd>{{ modeLabel(subscription.billing_mode) }}</dd>
                </div>
                <div v-if="subscription.comped_until">
                    <dt class="text-muted-foreground">
                        {{ t('billing::billing.overview.comped_until') }}
                    </dt>
                    <dd>{{ formatDate(subscription.comped_until) }}</dd>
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
                <div v-if="subscription.canceled_at">
                    <dt class="text-muted-foreground">
                        {{ t('billing::billing.overview.canceled_at') }}
                    </dt>
                    <dd>{{ formatDate(subscription.canceled_at) }}</dd>
                </div>
            </dl>
        </PageSection>

        <PageSection
            v-if="checkout_return"
            class="text-sm"
            role="status"
            aria-live="polite"
        >
            <p class="font-medium">
                {{ t('billing::checkout.return_title') }}
            </p>
            <p class="mt-1 text-muted-foreground">
                {{ t('billing::checkout.return_description') }}
            </p>
        </PageSection>

        <PageSection
            v-if="price_change"
            class="flex flex-col gap-2 text-sm"
            role="status"
        >
            <p class="font-medium">
                {{
                    t('billing::changes.price_change.title', {
                        date: formatDate(price_change.effective_at),
                    })
                }}
            </p>
            <p class="text-muted-foreground">
                {{
                    t('billing::changes.price_change.description', {
                        old: price_change.old,
                        new: price_change.new,
                        date: formatDate(price_change.effective_at),
                    })
                }}
            </p>
        </PageSection>

        <PageSection
            v-if="cancellation.scheduled"
            class="flex flex-col gap-2 text-sm"
            role="status"
        >
            <p class="font-medium">
                {{ t('billing::changes.cancellation.scheduled_title') }}
            </p>
            <p class="text-muted-foreground">
                {{
                    cancellation.effective_at
                        ? t(
                              'billing::changes.cancellation.scheduled_description',
                              {
                                  date: formatDate(cancellation.effective_at),
                              },
                          )
                        : t('billing::changes.cancellation.scheduled_no_date')
                }}
            </p>
            <p v-if="cancellationError" class="text-destructive" role="alert">
                {{ cancellationError }}
            </p>
            <div v-if="cancellation.can_withdraw">
                <button
                    type="button"
                    class="h-10 rounded-lg border px-4 text-sm font-medium disabled:opacity-50"
                    :disabled="cancellationForm.processing"
                    @click="withdrawCancellation"
                >
                    {{ t('billing::changes.cancellation.withdraw') }}
                </button>
            </div>
        </PageSection>

        <PageSection
            v-if="can_change_plan || can_portal || cancellation.can_cancel"
            class="flex flex-col gap-3 text-sm"
        >
            <h2 class="font-medium">
                {{ t('billing::changes.manage.title') }}
            </h2>
            <p v-if="portalError" class="text-destructive" role="alert">
                {{ portalError }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-if="can_change_plan"
                    :href="plansRoute.url()"
                    class="inline-flex h-10 items-center rounded-lg border px-4 font-medium"
                >
                    {{ t('billing::changes.manage.change_plan') }}
                </Link>
                <button
                    v-if="can_portal"
                    type="button"
                    class="h-10 rounded-lg border px-4 font-medium disabled:opacity-50"
                    :disabled="portalForm.processing"
                    @click="openPortal"
                >
                    {{ t('billing::changes.manage.portal') }}
                </button>
            </div>
            <div v-if="cancellation.can_cancel" class="flex flex-col gap-2">
                <p
                    v-if="cancellationError"
                    class="text-destructive"
                    role="alert"
                >
                    {{ cancellationError }}
                </p>
                <template v-if="confirmingCancel">
                    <p class="text-muted-foreground">
                        {{ t('billing::changes.cancellation.confirm') }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="h-10 rounded-lg bg-destructive px-4 font-medium text-white disabled:opacity-50"
                            :disabled="cancellationForm.processing"
                            @click="cancelAtPeriodEnd"
                        >
                            {{
                                t(
                                    'billing::changes.cancellation.confirm_submit',
                                )
                            }}
                        </button>
                        <button
                            type="button"
                            class="h-10 rounded-lg border px-4 font-medium"
                            @click="confirmingCancel = false"
                        >
                            {{ t('billing::changes.cancellation.keep') }}
                        </button>
                    </div>
                </template>
                <div v-else>
                    <button
                        type="button"
                        class="h-10 rounded-lg border px-4 font-medium"
                        @click="confirmingCancel = true"
                    >
                        {{ t('billing::changes.cancellation.start') }}
                    </button>
                </div>
            </div>
        </PageSection>

        <ActionLinkBar v-if="invoices_enabled || referrals_enabled">
            <ActionLink v-if="invoices_enabled" :href="invoicesIndex().url">
                {{ t('billing::invoices.link') }}
            </ActionLink>
            <ActionLink v-if="referrals_enabled" :href="referralsShow().url">
                {{ t('billing::referrals.link') }}
            </ActionLink>
        </ActionLinkBar>

        <PageSection
            as="form"
            v-if="can_redeem"
            class="flex flex-col gap-2"
            @submit.prevent="redeem"
        >
            <h2 class="font-medium">
                {{ t('billing::coupons.redeem.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('billing::coupons.redeem.description') }}
            </p>
            <div class="flex flex-wrap items-start gap-2">
                <label class="flex min-w-64 flex-col gap-1 text-sm">
                    <span class="sr-only">
                        {{ t('billing::coupons.redeem.label') }}
                    </span>
                    <input
                        v-model="redeemForm.code"
                        type="text"
                        autocomplete="off"
                        :placeholder="t('billing::coupons.redeem.placeholder')"
                        class="h-10 rounded-lg border px-3 font-mono"
                    />
                    <span
                        v-if="redeemForm.errors.code"
                        class="text-xs text-destructive"
                        role="alert"
                    >
                        {{ redeemForm.errors.code }}
                    </span>
                </label>
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="redeemForm.processing || redeemForm.code === ''"
                >
                    {{ t('billing::coupons.redeem.submit') }}
                </button>
            </div>
        </PageSection>

        <Link
            :href="plansRoute.url()"
            class="text-sm underline underline-offset-4"
        >
            {{ t('billing::prices.plans.nav') }}
        </Link>
    </PageContainer>
</template>
