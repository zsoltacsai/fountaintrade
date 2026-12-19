<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { index as posIndex } from '@/routes/pos';

type ReceiptLine = {
    id: number;
    description: string;
    quantity: string;
    unit_price_net_formatted: string;
    vat_rate_bp: number;
    gross_total_formatted: string;
};

type ReceiptVatRow = {
    vat_rate_bp: number;
    net_formatted: string;
    vat_formatted: string;
    gross_formatted: string;
};

type ReceiptReturnRow = {
    id: number;
    receipt_number: string | null;
    type_label: string;
    refund_method_label: string;
    gross_total_formatted: string;
    returned_at: string;
    returned_at_formatted: string;
    reason: string | null;
};

type Receipt = {
    sale_id: number;
    receipt_number: string | null;
    completed_at: string;
    completed_at_formatted: string;
    payment_method_label: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    rounding_total: number;
    rounding_total_formatted: string;
    payable_total_formatted: string;
    paid_total_formatted: string;
    change_total_formatted: string;
    note: string | null;
    receipt_url: string;
    qr_data_uri: string;
    merchant: {
        name: string;
        company_name: string | null;
        tax_number: string | null;
    };
    location: {
        id: number;
        name: string;
        code: string;
        address: string | null;
    };
    lines: ReceiptLine[];
    vat_breakdown: ReceiptVatRow[];
    returns: ReceiptReturnRow[];
    returned_gross_total: number;
    returned_gross_total_formatted: string;
    effective_gross_total_formatted: string;
};

defineProps<{
    receipt: Receipt;
    isPublic: boolean;
    documentKind: 'slip' | 'receipt';
}>();

const { t, formatQuantity } = useI18n();

const printPage = (): void => {
    window.print();
};
</script>

<template>
    <Head
        :title="
            t(`pos::document.${documentKind}.title`, {
                id: receipt.receipt_number ?? receipt.sale_id,
            })
        "
    />

    <div
        class="mx-auto flex w-full max-w-md flex-col gap-4 p-6 print:max-w-none print:p-2"
    >
        <div class="flex items-center justify-between gap-3 print:hidden">
            <Link
                v-if="!isPublic"
                :href="posIndex.url()"
                class="text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.actions.back_to_pos') }}
            </Link>
            <Button type="button" size="sm" @click="printPage">
                <Printer class="size-4" />
                {{ t(`pos::document.${documentKind}.print`) }}
            </Button>
        </div>

        <div
            class="receipt-sheet flex flex-col gap-4 rounded-lg border border-border bg-card p-6 text-sm text-foreground print:border-0 print:bg-white print:p-0 print:text-black"
        >
            <header
                class="flex flex-col items-center gap-1 border-b border-dashed border-border pb-4 text-center print:border-black"
            >
                <h1 class="text-base font-bold">
                    {{ receipt.merchant.company_name ?? receipt.merchant.name }}
                </h1>
                <p v-if="receipt.merchant.tax_number" class="text-xs">
                    {{ t('pos::pos.receipt.tax_number') }}:
                    {{ receipt.merchant.tax_number }}
                </p>
                <p class="text-xs">
                    {{ receipt.location.name }}
                    <span v-if="receipt.location.address">
                        · {{ receipt.location.address }}
                    </span>
                </p>
            </header>

            <div
                class="flex flex-col gap-1 border-b border-dashed border-border pb-3 text-xs print:border-black"
            >
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.receipt.sale_number') }}</span>
                    <span class="font-mono font-medium">{{
                        receipt.receipt_number ?? `#${receipt.sale_id}`
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.receipt.date') }}</span>
                    <span>{{ receipt.completed_at_formatted }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.receipt.payment_method') }}</span>
                    <span>{{ receipt.payment_method_label }}</span>
                </div>
            </div>

            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr
                        class="border-b border-border text-left print:border-black"
                    >
                        <th scope="col" class="py-1.5 font-medium">
                            {{ t('pos::pos.receipt.item') }}
                        </th>
                        <th scope="col" class="py-1.5 text-right font-medium">
                            {{ t('pos::pos.receipt.qty') }}
                        </th>
                        <th scope="col" class="py-1.5 text-right font-medium">
                            {{ t('pos::pos.receipt.vat_rate') }}
                        </th>
                        <th scope="col" class="py-1.5 text-right font-medium">
                            {{ t('pos::pos.receipt.gross') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in receipt.lines"
                        :key="line.id"
                        class="border-b border-border/50 print:border-black/20"
                    >
                        <td class="py-1.5 pr-2">
                            <div>{{ line.description }}</div>
                            <div
                                class="text-[11px] text-muted-foreground print:text-black/70"
                            >
                                {{ line.unit_price_net_formatted }}
                            </div>
                        </td>
                        <td class="py-1.5 text-right font-mono">
                            {{ formatQuantity(line.quantity) }}
                        </td>
                        <td class="py-1.5 text-right">
                            {{ Math.trunc(line.vat_rate_bp / 100) }}%
                        </td>
                        <td class="py-1.5 text-right font-medium">
                            {{ line.gross_total_formatted }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <div
                class="flex flex-col gap-1 border-b border-dashed border-border pb-3 text-xs print:border-black"
            >
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.totals.net') }}</span>
                    <span>{{ receipt.net_total_formatted }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.totals.vat') }}</span>
                    <span>{{ receipt.vat_total_formatted }}</span>
                </div>
                <div class="flex justify-between text-sm font-bold">
                    <span>{{ t('pos::pos.totals.gross') }}</span>
                    <span>{{ receipt.gross_total_formatted }}</span>
                </div>
                <div
                    v-if="receipt.rounding_total !== 0"
                    class="flex justify-between"
                >
                    <span>{{ t('pos::pos.totals.rounding') }}</span>
                    <span>{{ receipt.rounding_total_formatted }}</span>
                </div>
                <div
                    v-if="receipt.rounding_total !== 0"
                    class="flex justify-between font-bold"
                >
                    <span>{{ t('pos::pos.totals.payable') }}</span>
                    <span>{{ receipt.payable_total_formatted }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.totals.paid') }}</span>
                    <span>{{ receipt.paid_total_formatted }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('pos::pos.totals.change') }}</span>
                    <span>{{ receipt.change_total_formatted }}</span>
                </div>
            </div>

            <div class="flex flex-col gap-1 text-xs">
                <div class="font-semibold">
                    {{ t('pos::pos.receipt.vat_summary') }}
                </div>
                <div
                    v-for="row in receipt.vat_breakdown"
                    :key="row.vat_rate_bp"
                    class="flex justify-between"
                >
                    <span>{{ Math.trunc(row.vat_rate_bp / 100) }}%</span>
                    <span>
                        {{ row.net_formatted }} + {{ row.vat_formatted }} =
                        {{ row.gross_formatted }}
                    </span>
                </div>
            </div>

            <div
                v-if="receipt.returns.length > 0"
                class="flex flex-col gap-1 border-t border-dashed border-border pt-3 text-xs print:border-black"
            >
                <div class="font-semibold">
                    {{ t('pos::pos.receipt.returns_notice') }}
                </div>
                <div
                    v-for="ret in receipt.returns"
                    :key="ret.id"
                    class="flex justify-between"
                >
                    <span>
                        {{ ret.receipt_number ?? `#${ret.id}` }}
                        ({{ ret.type_label }})
                    </span>
                    <span>-{{ ret.gross_total_formatted }}</span>
                </div>
                <div class="flex justify-between font-bold">
                    <span>{{ t('pos::pos.totals.effective') }}</span>
                    <span>{{ receipt.effective_gross_total_formatted }}</span>
                </div>
            </div>

            <div
                class="flex flex-col items-center gap-2 border-t border-dashed border-border pt-4 text-center print:border-black"
            >
                <img
                    :src="receipt.qr_data_uri"
                    :alt="t(`pos::document.${documentKind}.qr_alt`)"
                    class="size-36 bg-white p-1"
                />
                <div class="text-[11px] text-muted-foreground print:text-black">
                    {{ t('pos::pos.receipt.verify_link') }}
                </div>
                <a
                    :href="receipt.receipt_url"
                    class="max-w-full font-mono text-[10px] break-all text-primary underline print:text-black print:no-underline"
                >
                    {{ receipt.receipt_url }}
                </a>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    @page {
        margin: 8mm;
    }
}
</style>
