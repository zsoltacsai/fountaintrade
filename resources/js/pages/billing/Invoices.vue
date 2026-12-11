<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import type { MoneyValue } from '@/types';
import { overview } from '@/routes/billing';

type InvoiceRow = {
    id: string;
    paid_at: string | null;
    period_start: string | null;
    period_end: string | null;
    gross: MoneyValue;
    can_download: boolean;
};

defineProps<{
    invoices: InvoiceRow[];
}>();

const { t, formatCurrency, formatDate } = useI18n();
</script>

<template>
    <Head :title="t('billing::invoices.title')" />

    <div class="mx-auto flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            :title="t('billing::invoices.title')"
            :description="t('billing::invoices.description')"
        />

        <p v-if="invoices.length === 0" class="text-sm text-muted-foreground">
            {{ t('billing::invoices.empty') }}
        </p>

        <table v-else class="w-full text-left text-sm">
            <thead>
                <tr class="border-b text-muted-foreground">
                    <th class="py-2 pr-4 font-medium">
                        {{ t('billing::invoices.paid_at') }}
                    </th>
                    <th class="py-2 pr-4 font-medium">
                        {{ t('billing::invoices.period') }}
                    </th>
                    <th class="py-2 pr-4 font-medium">
                        {{ t('billing::invoices.amount') }}
                    </th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="invoice in invoices"
                    :key="invoice.id"
                    class="border-b"
                >
                    <td class="py-2 pr-4">
                        {{ invoice.paid_at ? formatDate(invoice.paid_at) : '' }}
                    </td>
                    <td class="py-2 pr-4">
                        <template
                            v-if="invoice.period_start && invoice.period_end"
                        >
                            {{ formatDate(invoice.period_start) }} –
                            {{ formatDate(invoice.period_end) }}
                        </template>
                    </td>
                    <td class="py-2 pr-4">
                        {{ formatCurrency(invoice.gross) }}
                    </td>
                    <td class="py-2 text-right">
                        <a
                            v-if="invoice.can_download"
                            :href="`/app/billing/invoices/${invoice.id}/pdf`"
                            class="underline"
                        >
                            {{ t('billing::invoices.download') }}
                        </a>
                        <span v-else class="text-muted-foreground">{{
                            t('billing::invoices.pending')
                        }}</span>
                    </td>
                </tr>
            </tbody>
        </table>

        <Link :href="overview().url" class="text-sm underline">
            {{ t('billing::invoices.back') }}
        </Link>
    </div>
</template>
