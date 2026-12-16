<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import type { MoneyValue } from '@/types';
import { overview } from '@/routes/billing';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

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

    <PageContainer width="3xl">
        <Heading
            :title="t('billing::invoices.title')"
            :description="t('billing::invoices.description')"
        />

        <p v-if="invoices.length === 0" class="text-sm text-muted-foreground">
            {{ t('billing::invoices.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('billing::invoices.paid_at') }}
                        </TableHead>
                        <TableHead>
                            {{ t('billing::invoices.period') }}
                        </TableHead>
                        <TableHead>
                            {{ t('billing::invoices.amount') }}
                        </TableHead>
                        <TableHead></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="invoice in invoices" :key="invoice.id">
                        <TableCell>
                            {{
                                invoice.paid_at
                                    ? formatDate(invoice.paid_at)
                                    : ''
                            }}
                        </TableCell>
                        <TableCell>
                            <template
                                v-if="
                                    invoice.period_start && invoice.period_end
                                "
                            >
                                {{ formatDate(invoice.period_start) }} –
                                {{ formatDate(invoice.period_end) }}
                            </template>
                        </TableCell>
                        <TableCell>
                            {{ formatCurrency(invoice.gross) }}
                        </TableCell>
                        <TableCell class="text-right">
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
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <Link :href="overview().url" class="text-sm underline">
            {{ t('billing::invoices.back') }}
        </Link>
    </PageContainer>
</template>
