<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useBillingLabels } from '@/composables/useBillingLabels';
import { useI18n } from '@/composables/useI18n';
import {
    index as billingIndex,
    show as tenantShow,
} from '@/routes/admin/billing';
import { index as couponsIndex } from '@/routes/admin/billing/coupons';
import { index as paymentsIndex } from '@/routes/admin/billing/payments';
import { index as pricesIndex } from '@/routes/admin/billing/prices';

type SubscriptionRow = {
    public_id: string;
    status: string;
    billing_mode: string;
    plan: string;
    comped_until: string | null;
    canceled_at: string | null;
};

type TenantRow = {
    id: number;
    name: string;
    slug: string;
    plan: string | null;
    plan_name: string | null;
    subscription: SubscriptionRow | null;
    drift: boolean;
};

type Paginator = {
    data: TenantRow[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    tenants: Paginator;
    filters: { search: string };
    coupons_enabled: boolean;
    payments_enabled: boolean;
}>();

const { t, formatDate } = useI18n();
const { statusLabel } = useBillingLabels();

const search = ref(props.filters.search);

function apply(): void {
    router.get(
        billingIndex.url(),
        { search: search.value },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head :title="t('billing::billing.admin.title')" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ t('billing::billing.admin.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('billing::billing.admin.description') }}
                </p>
            </div>
            <div class="flex gap-4 text-sm">
                <Link
                    :href="pricesIndex.url()"
                    class="underline underline-offset-4"
                >
                    {{ t('billing::prices.admin.nav') }}
                </Link>
                <Link
                    v-if="coupons_enabled"
                    :href="couponsIndex.url()"
                    class="underline underline-offset-4"
                >
                    {{ t('billing::coupons.admin.nav') }}
                </Link>
                <Link
                    v-if="payments_enabled"
                    :href="paymentsIndex.url()"
                    class="underline underline-offset-4"
                >
                    {{ t('billing::payments.admin.nav') }}
                </Link>
                <Link href="/admin" class="underline underline-offset-4">
                    {{ t('admin.nav.dashboard') }}
                </Link>
            </div>
        </div>

        <form class="flex flex-wrap gap-2" @submit.prevent="apply">
            <input
                v-model="search"
                type="search"
                :placeholder="t('admin.tenants.search')"
                class="h-10 min-w-56 rounded-lg border px-3 text-sm"
            />
            <button
                type="submit"
                class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background"
            >
                {{ t('admin.tenants.filter') }}
            </button>
        </form>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-2 font-medium">
                            {{ t('admin.tenants.name') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{
                                t('billing::billing.admin.columns.subscription')
                            }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{ t('billing::billing.admin.columns.plan') }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{
                                t('billing::billing.admin.columns.comped_until')
                            }}
                        </th>
                        <th class="px-4 py-2 font-medium">
                            {{
                                t('billing::billing.admin.columns.entitlement')
                            }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="tenant in tenants.data"
                        :key="tenant.id"
                        class="border-t"
                    >
                        <td class="px-4 py-2">
                            <Link
                                :href="tenantShow.url(tenant.id)"
                                class="font-medium underline-offset-4 hover:underline"
                            >
                                {{ tenant.name }}
                            </Link>
                            <span
                                class="ml-2 font-mono text-xs text-muted-foreground"
                            >
                                {{ tenant.slug }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            <span
                                v-if="tenant.subscription === null"
                                class="text-muted-foreground"
                            >
                                {{ t('billing::billing.status.none') }}
                            </span>
                            <span
                                v-else
                                class="rounded-full border px-2 py-0.5 text-xs"
                            >
                                {{ statusLabel(tenant.subscription.status) }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            {{ tenant.subscription?.plan ?? '—' }}
                        </td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{
                                tenant.subscription?.comped_until
                                    ? formatDate(
                                          tenant.subscription.comped_until,
                                      )
                                    : '—'
                            }}
                        </td>
                        <td class="px-4 py-2">
                            <span
                                v-if="tenant.drift"
                                class="rounded-full border border-amber-500 px-2 py-0.5 text-xs text-amber-700"
                                role="status"
                            >
                                {{ t('billing::billing.admin.drift.badge') }}
                            </span>
                            <span v-else class="text-muted-foreground">
                                {{ tenant.plan_name ?? '—' }}
                            </span>
                        </td>
                    </tr>
                    <tr v-if="tenants.data.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            {{ t('admin.tenants.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex items-center justify-between text-sm">
            <span class="text-muted-foreground">
                {{
                    t('admin.tenants.page', {
                        current: tenants.current_page,
                        last: tenants.last_page,
                    })
                }}
            </span>
            <div class="flex gap-2">
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="tenants.prev_page_url === null"
                    @click="
                        router.get(
                            tenants.prev_page_url ?? billingIndex.url(),
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.previous') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="tenants.next_page_url === null"
                    @click="
                        router.get(
                            tenants.next_page_url ?? billingIndex.url(),
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.next') }}
                </button>
            </div>
        </div>
    </div>
</template>
