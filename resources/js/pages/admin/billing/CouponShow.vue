<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import {
    deactivate as deactivateRoute,
    index as couponsIndex,
    revoke as revokeRoute,
} from '@/routes/admin/billing/coupons';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type CodeRow = {
    id: number;
    hint: string;
    status: 'available' | 'redeemed' | 'revoked';
    redeemed_at: string | null;
    tenant: string | null;
};

const props = defineProps<{
    coupon: {
        id: number;
        name: string;
        plan: string | null;
        months: number | null;
        issued_to: string | null;
        countries: string[] | null;
        expires_at: string | null;
        is_active: boolean;
    };
    codes: CodeRow[];
    new_codes: string[] | null;
}>();

const { t, formatDateTime } = useI18n();

const deactivateForm = useForm({ reason: '' });
const revokeForm = useForm({ reason: '' });

const csvHref = computed(() =>
    props.new_codes === null
        ? ''
        : `data:text/csv;charset=utf-8,${encodeURIComponent(`code\n${props.new_codes.join('\n')}\n`)}`,
);

function deactivate(): void {
    deactivateForm.post(deactivateRoute.url(props.coupon.id), {
        preserveScroll: true,
        onSuccess: () => deactivateForm.reset(),
    });
}

function revoke(code: CodeRow): void {
    revokeForm.post(revokeRoute.url(code.id), {
        preserveScroll: true,
        onSuccess: () => revokeForm.reset(),
    });
}
</script>

<template>
    <Head :title="coupon.name" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ coupon.name }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ coupon.plan }} ·
                    {{
                        coupon.months === null
                            ? t('billing::coupons.admin.show.unlimited')
                            : t('billing::coupons.admin.show.months', {
                                  months: coupon.months,
                              })
                    }}
                    <span v-if="coupon.issued_to">
                        · {{ coupon.issued_to }}</span
                    >
                </p>
            </div>
            <Link
                :href="couponsIndex.url()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('billing::coupons.admin.title') }}
            </Link>
        </div>

        <section
            v-if="new_codes"
            class="rounded-xl border border-amber-500 p-4"
            role="status"
        >
            <h2 class="font-medium">
                {{ t('billing::coupons.admin.created.title') }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('billing::coupons.admin.created.warning') }}
            </p>
            <ul class="mt-3 grid gap-1 font-mono text-sm sm:grid-cols-2">
                <li v-for="code in new_codes" :key="code">{{ code }}</li>
            </ul>
            <a
                :href="csvHref"
                download="codes.csv"
                class="mt-3 inline-block text-sm underline underline-offset-4"
            >
                {{ t('billing::coupons.admin.created.download') }}
            </a>
        </section>

        <PageSection
            as="form"
            v-if="coupon.is_active"
            class="flex flex-wrap items-end gap-2"
            @submit.prevent="deactivate"
        >
            <label class="flex min-w-64 flex-1 flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.show.reason') }}</span>
                <input
                    v-model="deactivateForm.reason"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="deactivateForm.errors.reason"
                    class="text-xs text-destructive"
                    role="alert"
                >
                    {{ deactivateForm.errors.reason }}
                </span>
            </label>
            <button
                type="submit"
                class="h-10 rounded-lg border px-4 text-sm"
                :disabled="deactivateForm.processing"
            >
                {{ t('billing::coupons.admin.show.deactivate') }}
            </button>
        </PageSection>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">
                {{ t('billing::coupons.admin.show.codes') }}
            </h2>
            <label class="flex max-w-md flex-col gap-1 text-sm">
                <span>{{ t('billing::coupons.admin.show.reason') }}</span>
                <input
                    v-model="revokeForm.reason"
                    type="text"
                    class="h-10 rounded-lg border px-3"
                />
                <span
                    v-if="revokeForm.errors.reason"
                    class="text-xs text-destructive"
                    role="alert"
                >
                    {{ revokeForm.errors.reason }}
                </span>
            </label>
            <PageSection as="div" flush>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('billing::coupons.admin.show.hint') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::coupons.admin.columns.status') }}
                            </TableHead>
                            <TableHead>
                                {{ t('billing::coupons.admin.show.tenant') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t('billing::coupons.admin.show.redeemed_at')
                                }}
                            </TableHead>
                            <TableHead></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="code in codes" :key="code.id">
                            <TableCell class="font-mono">
                                …{{ code.hint }}
                            </TableCell>
                            <TableCell>
                                {{
                                    t(
                                        `billing::coupons.admin.code_status.${code.status}`,
                                    )
                                }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ code.tenant ?? '—' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{
                                    code.redeemed_at
                                        ? formatDateTime(code.redeemed_at)
                                        : '—'
                                }}
                            </TableCell>
                            <TableCell class="text-right">
                                <button
                                    v-if="code.status === 'available'"
                                    type="button"
                                    class="rounded-lg border px-3 py-1 text-xs"
                                    :disabled="revokeForm.processing"
                                    @click="revoke(code)"
                                >
                                    {{
                                        t('billing::coupons.admin.show.revoke')
                                    }}
                                </button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </PageSection>
        </section>
    </PageContainer>
</template>
