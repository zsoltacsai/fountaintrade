<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import type { MoneyValue } from '@/types';

const { t, formatCurrency, formatDateTime } = useI18n();

const huf = (amount: number): MoneyValue => ({
    amount,
    currency: 'HUF',
    fractionDigits: 0,
});

const lines = [
    { label: 'welcome.receipt.item_bread', quantity: 1, unitPrice: 890 },
    { label: 'welcome.receipt.item_milk', quantity: 2, unitPrice: 429 },
    { label: 'welcome.receipt.item_coffee', quantity: 1, unitPrice: 2490 },
];

const total = computed(() =>
    lines.reduce((sum, line) => sum + line.quantity * line.unitPrice, 0),
);

const issuedAt = new Date(2026, 10, 29, 9, 41);

const barcodeBars = [
    2, 1, 1, 3, 1, 2, 2, 1, 3, 1, 1, 2, 1, 3, 2, 1, 1, 1, 2, 3, 1, 2, 1, 1, 3,
    2, 1, 2, 1, 1, 2, 3, 1, 1, 2, 1,
];
</script>

<template>
    <figure
        role="img"
        :aria-label="t('welcome.receipt.label')"
        class="relative mx-auto w-full max-w-sm"
    >
        <div
            aria-hidden="true"
            class="absolute inset-x-6 -bottom-3 h-full rounded-md border border-border bg-muted"
        />
        <div
            aria-hidden="true"
            class="relative rounded-md border border-border bg-card p-6 font-mono text-[13px] leading-6 text-card-foreground shadow-sm"
        >
            <div class="text-center">
                <p class="font-semibold tracking-wide uppercase">
                    {{ t('welcome.receipt.shop') }}
                </p>
                <p class="text-foreground/70">
                    {{ formatDateTime(issuedAt, { timeStyle: 'short' }) }}
                </p>
            </div>

            <div class="my-4 border-t border-dashed border-border" />

            <ul class="space-y-1">
                <li
                    v-for="line in lines"
                    :key="line.label"
                    class="flex justify-between gap-4"
                >
                    <span class="truncate">
                        {{ line.quantity }} × {{ t(line.label) }}
                    </span>
                    <span class="tabular-nums">
                        {{
                            formatCurrency(huf(line.quantity * line.unitPrice))
                        }}
                    </span>
                </li>
            </ul>

            <div class="my-4 border-t border-dashed border-border" />

            <div class="flex justify-between gap-4 text-base font-semibold">
                <span>{{ t('welcome.receipt.total') }}</span>
                <span class="tabular-nums">
                    {{ formatCurrency(huf(total)) }}
                </span>
            </div>
            <p class="text-foreground/70">{{ t('welcome.receipt.paid') }}</p>

            <div
                class="mt-5 flex items-center gap-2 rounded-sm border border-border px-3 py-2 font-sans text-xs"
            >
                <span class="size-2 shrink-0 rounded-full bg-chart-2" />
                <span>{{ t('welcome.receipt.stock_status') }}</span>
            </div>

            <div class="mt-5 flex h-12 items-stretch justify-center gap-px">
                <span
                    v-for="(width, index) in barcodeBars"
                    :key="index"
                    class="bg-foreground"
                    :class="index % 2 === 1 ? 'opacity-0' : ''"
                    :style="{ width: `${width * 2}px` }"
                />
            </div>
        </div>
    </figure>
</template>
