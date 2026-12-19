<script setup lang="ts">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMilli } from './documents';
import { documentKindOf } from './documentKind';
import { formatDateTime, formatMoney, t } from './i18n';
import type { PaymentMethod } from './money';
import ReceiptView from './ReceiptView.vue';
import { useTerminal } from './terminal';
import type { ReturnDocument, SaleDocument, TerminalDocument } from './types';

const terminal = useTerminal();
const { state } = terminal;
const kind = computed(() => documentKindOf(state.settings));

const shown = computed(() => state.documents.slice(0, 40));
const viewing = ref<SaleDocument | null>(null);
const returning = ref<SaleDocument | null>(null);
const quantities = ref<Record<number, string>>({});
const refundMethod = ref<PaymentMethod>('cash');
const reason = ref('');
const problem = ref<string | null>(null);

function saleOf(uuid: string): SaleDocument | undefined {
    return state.documents.find(
        (document): document is SaleDocument =>
            document.kind === 'sale' && document.client_uuid === uuid,
    );
}

function total(document: TerminalDocument): string {
    if (document.kind === 'sale') {
        return formatMoney(
            document.view.payable,
            document.view.currency,
            document.view.fraction_digits,
        );
    }

    return t('pos::terminal.documents.return_lines', {
        count: document.lines.length,
    });
}

function detail(document: TerminalDocument): string | null {
    const result = document.result;

    if (result === null) {
        return null;
    }

    if (result.conflict_reason) {
        return t(`pos::terminal.conflict.${result.conflict_reason}`, {
            hours: terminal.windowHours.value,
        });
    }

    if (result.errors) {
        return Object.values(result.errors).flat().join(' ');
    }

    return (
        (result.flags ?? [])
            .map((flag) => t(`pos::terminal.flag.${flag}`))
            .join(', ') || null
    );
}

function startReturn(sale: SaleDocument): void {
    returning.value = sale;
    quantities.value = {};
    refundMethod.value = sale.view.payment_method;
    reason.value = '';
    problem.value = null;
}

async function submit(type: 'partial' | 'storno'): Promise<void> {
    const sale = returning.value;

    if (sale === null) {
        return;
    }

    const selected = new Map<number, string>();

    Object.entries(quantities.value).forEach(([lineNo, quantity]) => {
        if (quantity.trim() !== '') {
            selected.set(Number(lineNo), quantity);
        }
    });

    const outcome = await terminal.createReturn(
        sale,
        type,
        selected,
        refundMethod.value,
        reason.value,
    );

    if (outcome === 'ok') {
        returning.value = null;
        problem.value = null;

        return;
    }

    problem.value = outcome;
}

function remaining(sale: SaleDocument, lineNo: number): string {
    return formatMilli(terminal.remainingFor(sale).get(lineNo) ?? 0n);
}

function isReturn(document: TerminalDocument): document is ReturnDocument {
    return document.kind === 'return';
}
</script>

<template>
    <aside class="flex flex-col gap-3">
        <h2 class="font-medium">
            {{ t(`pos::terminal.document.${kind}.list_title`) }}
        </h2>

        <p v-if="shown.length === 0" class="text-sm text-muted-foreground">
            {{ t('pos::terminal.documents.empty') }}
        </p>

        <ul class="flex flex-col gap-2">
            <li
                v-for="document in shown"
                :key="document.client_uuid"
                class="flex flex-col gap-1 rounded-md border p-3 text-sm"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono">{{ document.receipt_number }}</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-xs"
                        :class="{
                            'bg-sky-100 text-sky-900':
                                document.status === 'pending',
                            'bg-emerald-100 text-emerald-900':
                                document.status === 'synced',
                            'bg-amber-100 text-amber-900':
                                document.status === 'conflict',
                            'bg-red-100 text-red-900':
                                document.status === 'invalid',
                        }"
                    >
                        {{ t(`pos::terminal.status.${document.status}`) }}
                    </span>
                </div>
                <div class="flex justify-between text-muted-foreground">
                    <span>
                        {{
                            isReturn(document)
                                ? t('pos::terminal.documents.return')
                                : t('pos::terminal.documents.sale')
                        }}
                        · {{ formatDateTime(document.created_at) }}
                    </span>
                    <span class="tabular-nums">{{ total(document) }}</span>
                </div>
                <p
                    v-if="detail(document)"
                    class="text-xs text-muted-foreground"
                >
                    {{ detail(document) }}
                </p>
                <p
                    v-if="
                        isReturn(document) && saleOf(document.sale_client_uuid)
                    "
                    class="text-xs text-muted-foreground"
                >
                    {{
                        t(`pos::terminal.document.${kind}.for_sale`, {
                            number:
                                saleOf(document.sale_client_uuid)
                                    ?.receipt_number ?? '',
                        })
                    }}
                </p>
                <div v-if="document.kind === 'sale'" class="flex gap-2 pt-1">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="viewing = document"
                    >
                        {{ t(`pos::terminal.document.${kind}.name`) }}
                    </Button>
                    <Button
                        v-if="terminal.canReturn(document)"
                        size="sm"
                        variant="outline"
                        @click="startReturn(document)"
                    >
                        {{ t('pos::terminal.documents.start_return') }}
                    </Button>
                </div>
            </li>
        </ul>

        <section
            v-if="returning"
            class="flex flex-col gap-3 rounded-md border p-3 text-sm"
        >
            <h3 class="font-medium">
                {{
                    t(`pos::terminal.document.${kind}.return_title`, {
                        number: returning.receipt_number,
                    })
                }}
            </h3>
            <ul class="flex flex-col gap-2">
                <li
                    v-for="line in returning.view.lines"
                    :key="line.line_no"
                    class="flex items-center gap-2"
                >
                    <span class="flex-1">{{ line.name }}</span>
                    <span class="text-xs text-muted-foreground">{{
                        t('pos::terminal.return.left', {
                            quantity: remaining(returning, line.line_no),
                        })
                    }}</span>
                    <Input
                        v-model="quantities[line.line_no]"
                        class="w-20"
                        inputmode="decimal"
                        :aria-label="t('pos::terminal.return.quantity')"
                    />
                </li>
            </ul>
            <label class="flex items-center gap-2">
                {{ t('pos::terminal.return.refund') }}
                <select
                    v-model="refundMethod"
                    class="rounded-md border bg-background px-2 py-1"
                >
                    <option value="cash">
                        {{ t('pos::terminal.method.cash') }}
                    </option>
                    <option value="card">
                        {{ t('pos::terminal.method.card') }}
                    </option>
                </select>
            </label>
            <Input
                v-model="reason"
                :placeholder="t('pos::terminal.return.reason')"
            />
            <p v-if="problem" class="text-destructive" role="alert">
                {{ t(`pos::terminal.return.problem.${problem}`) }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button size="sm" @click="submit('partial')">{{
                    t('pos::terminal.return.partial')
                }}</Button>
                <Button size="sm" variant="outline" @click="submit('storno')">{{
                    t('pos::terminal.return.storno')
                }}</Button>
                <Button size="sm" variant="ghost" @click="returning = null">{{
                    t('pos::terminal.return.cancel')
                }}</Button>
            </div>
        </section>

        <ReceiptView v-if="viewing" :sale="viewing" @close="viewing = null" />
    </aside>
</template>
