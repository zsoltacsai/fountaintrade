<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';
import { index as billingIndex } from '@/routes/admin/billing';
import {
    show as couponShow,
    store as couponStore,
} from '@/routes/admin/billing/coupons';
import { friend } from '@/routes/admin/billing/settings';

type CouponRow = {
    id: number;
    name: string;
    plan: string | null;
    months: number | null;
    issued_to: string | null;
    expires_at: string | null;
    is_active: boolean;
    codes_total: number;
    codes_redeemed: number;
    codes_revoked: number;
};

const props = defineProps<{
    friend_registration_enabled: boolean;
    plans: { slug: string; name: string }[];
    coupons: CouponRow[];
}>();

const { t, formatDate } = useI18n();

const friendForm = useForm({
    enabled: !props.friend_registration_enabled,
    reason: '',
});

const issueForm = useForm({
    name: '',
    plan:
        props.plans.find((plan) => plan.slug === 'friend')?.slug ??
        props.plans[0]?.slug ??
        '',
    months: null as number | null,
    expires_at: '',
    issued_to: '',
    countries_text: '',
    count: 1,
    reason: '',
});

function toggleFriend(): void {
    friendForm.enabled = !props.friend_registration_enabled;
    friendForm.post(friend.url(), {
        preserveScroll: true,
        onSuccess: () => friendForm.reset('reason'),
    });
}

function issue(): void {
    issueForm
        .transform((data) => ({
            name: data.name,
            plan: data.plan,
            months: data.months,
            expires_at: data.expires_at === '' ? null : data.expires_at,
            issued_to: data.issued_to,
            countries: data.countries_text
                .split(',')
                .map((country) => country.trim())
                .filter((country) => country !== ''),
            count: data.count,
            reason: data.reason,
        }))
        .post(couponStore.url());
}
</script>

<template>
    <Head :title="t('billing::coupons.admin.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('billing::coupons.admin.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('billing::coupons.admin.description') }}
                </p>
            </div>
            <Link
                :href="billingIndex.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('billing::coupons.admin.back') }}
            </Link>
        </div>

        <section class="flex flex-col gap-3 rounded-xl border p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-medium">
                        {{ t('billing::coupons.admin.friend.title') }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('billing::coupons.admin.friend.description') }}
                    </p>
                </div>
                <span
                    class="rounded-full border px-3 py-1 text-sm"
                    role="status"
                >
                    {{
                        friend_registration_enabled
                            ? t('billing::coupons.admin.friend.on')
                            : t('billing::coupons.admin.friend.off')
                    }}
                </span>
            </div>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="toggleFriend"
            >
                <label class="flex min-w-64 flex-1 flex-col gap-1 text-sm">
                    <span>{{ t('billing::billing.admin.reason') }}</span>
                    <input
                        v-model="friendForm.reason"
                        type="text"
                        class="h-10 rounded-lg border px-3"
                    />
                    <span
                        v-if="friendForm.errors.reason"
                        class="text-xs text-destructive"
                        role="alert"
                    >
                        {{ friendForm.errors.reason }}
                    </span>
                </label>
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="friendForm.processing"
                >
                    {{
                        friend_registration_enabled
                            ? t('billing::coupons.admin.friend.disable')
                            : t('billing::coupons.admin.friend.enable')
                    }}
                </button>
            </form>
        </section>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.name') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.plan') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.issued_to') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.codes') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.expires') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::coupons.admin.columns.status') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="coupon in coupons"
                        :key="coupon.id"
                        class="border-t"
                    >
                        <td class="px-4 py-2">
                            <Link
                                :href="couponShow.url(coupon.id)"
                                class="font-medium underline-offset-4 hover:underline"
                            >
                                {{ coupon.name }}
                            </Link>
                        </td>
                        <td class="px-4 py-2">{{ coupon.plan ?? '—' }}</td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{ coupon.issued_to ?? '—' }}
                        </td>
                        <td class="px-4 py-2">
                            {{ coupon.codes_redeemed }} /
                            {{ coupon.codes_total }}
                        </td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{
                                coupon.expires_at
                                    ? formatDate(coupon.expires_at)
                                    : '—'
                            }}
                        </td>
                        <td class="px-4 py-2">
                            <span
                                class="rounded-full border px-2 py-0.5 text-xs"
                            >
                                {{
                                    coupon.is_active
                                        ? t(
                                              'billing::coupons.admin.status.active',
                                          )
                                        : t(
                                              'billing::coupons.admin.status.inactive',
                                          )
                                }}
                            </span>
                        </td>
                    </tr>
                    <tr v-if="coupons.length === 0">
                        <td
                            colspan="6"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            {{ t('billing::coupons.admin.show.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form
            class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2"
            @submit.prevent="issue"
        >
            <h2 class="text-lg font-medium sm:col-span-2">
                {{ t('billing::coupons.admin.new.title') }}
            </h2>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.name') }}</span>
                <input
                    v-model="issueForm.name"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="issueForm.errors.name"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.name }}</span
                >
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.plan') }}</span>
                <select
                    v-model="issueForm.plan"
                    class="h-10 rounded-lg border px-3"
                >
                    <option
                        v-for="plan in plans"
                        :key="plan.slug"
                        :value="plan.slug"
                    >
                        {{ plan.name }}
                    </option>
                </select>
                <span
                    v-if="issueForm.errors.plan"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.plan }}</span
                >
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.months') }}</span>
                <input
                    v-model.number="issueForm.months"
                    type="number"
                    min="1"
                    max="120"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="issueForm.errors.months"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.months }}</span
                >
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.expires_at') }}</span>
                <input
                    v-model="issueForm.expires_at"
                    type="date"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="issueForm.errors.expires_at"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.expires_at }}</span
                >
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.issued_to') }}</span>
                <input
                    v-model="issueForm.issued_to"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.countries') }}</span>
                <input
                    v-model="issueForm.countries_text"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.count') }}</span>
                <input
                    v-model.number="issueForm.count"
                    type="number"
                    min="1"
                    max="200"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="issueForm.errors.count"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.count }}</span
                >
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.new.reason') }}</span>
                <input
                    v-model="issueForm.reason"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="issueForm.errors.reason"
                    class="text-xs text-destructive"
                    role="alert"
                    >{{ issueForm.errors.reason }}</span
                >
            </label>
            <div class="sm:col-span-2">
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="issueForm.processing"
                >
                    {{ t('billing::coupons.admin.new.submit') }}
                </button>
            </div>
        </form>
    </div>
</template>
