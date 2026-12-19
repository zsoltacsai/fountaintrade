<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { documentKindOf } from './documentKind';
import { formatDateTime, formatMoney, formatQuantity, t } from './i18n';
import { parseMajor } from './money';
import { encodeQr, qrPath } from './qr';
import { useTerminal } from './terminal';
import type { SaleDocument } from './types';

const props = defineProps<{ sale: SaleDocument }>();

defineEmits<{ close: [] }>();

const { state } = useTerminal();
const kind = computed(() => documentKindOf(state.settings));

const view = computed(() => props.sale.view);
const url = computed(
    () => `${window.location.origin}/receipt/${props.sale.receipt_token}`,
);
const qr = computed(() => {
    try {
        const matrix = encodeQr(url.value);

        return { size: matrix.length, path: qrPath(matrix) };
    } catch {
        return null;
    }
});

function money(minor: number): string {
    return formatMoney(minor, view.value.currency, view.value.fraction_digits);
}

function unitPrice(value: string): string {
    return money(parseMajor(value, view.value.fraction_digits) ?? 0);
}

function print(): void {
    window.print();
}
</script>

<template>
    <div
        class="fixed inset-0 z-50 overflow-auto bg-background p-4 print:static print:overflow-visible print:p-0"
    >
        <article class="mx-auto flex w-full max-w-sm flex-col gap-3 text-sm">
            <header class="text-center">
                <h2 class="text-lg font-semibold">
                    {{ state.settings?.location?.name }}
                </h2>
                <p class="font-mono">{{ sale.receipt_number }}</p>
                <p>{{ formatDateTime(sale.created_at) }}</p>
            </header>

            <table class="w-full">
                <tbody>
                    <tr
                        v-for="line in view.lines"
                        :key="line.line_no"
                        class="align-top"
                    >
                        <td class="pr-2">
                            {{ line.name }}
                            <div class="text-xs text-muted-foreground">
                                {{ formatQuantity(line.quantity) }} ×
                                {{ unitPrice(line.unit_price) }}
                            </div>
                        </td>
                        <td class="text-right tabular-nums">
                            {{ money(line.gross) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <dl class="grid grid-cols-[1fr_auto] gap-1 border-t pt-2">
                <dt>{{ t('pos::terminal.receipt.net') }}</dt>
                <dd class="text-right tabular-nums">{{ money(view.net) }}</dd>
                <dt>{{ t('pos::terminal.receipt.vat') }}</dt>
                <dd class="text-right tabular-nums">{{ money(view.vat) }}</dd>
                <dt>{{ t('pos::terminal.sale.total') }}</dt>
                <dd class="text-right tabular-nums">{{ money(view.gross) }}</dd>
                <template v-if="view.rounding !== 0">
                    <dt>{{ t('pos::terminal.sale.rounding') }}</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(view.rounding) }}
                    </dd>
                </template>
                <dt class="font-semibold">
                    {{ t('pos::terminal.sale.payable') }}
                </dt>
                <dd class="text-right font-semibold tabular-nums">
                    {{ money(view.payable) }}
                </dd>
                <dt>{{ t(`pos::terminal.method.${view.payment_method}`) }}</dt>
                <dd class="text-right tabular-nums">{{ money(view.paid) }}</dd>
                <template v-if="view.change > 0">
                    <dt>{{ t('pos::terminal.receipt.change') }}</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(view.change) }}
                    </dd>
                </template>
            </dl>

            <div
                v-if="qr"
                class="mx-auto flex w-40 flex-col items-center gap-1"
            >
                <svg
                    :viewBox="`-2 -2 ${qr.size + 4} ${qr.size + 4}`"
                    class="w-full bg-white"
                    shape-rendering="crispEdges"
                    role="img"
                    :aria-label="t(`pos::terminal.document.${kind}.qr`)"
                >
                    <path :d="qr.path" fill="#000" />
                </svg>
                <p class="text-center text-xs text-muted-foreground">
                    {{ t(`pos::terminal.document.${kind}.qr_hint`) }}
                </p>
            </div>

            <p
                v-if="sale.status === 'pending'"
                class="text-center text-xs text-muted-foreground print:hidden"
            >
                {{ t('pos::terminal.receipt.pending') }}
            </p>

            <div class="flex justify-center gap-2 print:hidden">
                <Button @click="print()">{{
                    t('pos::terminal.receipt.print')
                }}</Button>
                <Button variant="outline" @click="$emit('close')">{{
                    t('pos::terminal.receipt.close')
                }}</Button>
            </div>
        </article>
    </div>
</template>
