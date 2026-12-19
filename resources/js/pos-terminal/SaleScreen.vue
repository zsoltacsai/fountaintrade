<script setup lang="ts">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { canSell } from './clock';
import { documentKindOf } from './documentKind';
import { vatRateFor } from './documents';
import { formatMoney, t } from './i18n';
import { lineAmounts, parseMajor } from './money';
import type { CatalogProduct } from './types';
import { useTerminal } from './terminal';

const terminal = useTerminal();
const { state, totals, lock, changeDue } = terminal;

const term = ref('');
const prices = ref<Record<number, string>>({});
const unknownProduct = ref(false);

const settings = computed(() => state.settings);
const kind = computed(() => documentKindOf(settings.value));
const results = computed(() => terminal.search(term.value));
const sellable = computed(() => canSell(lock.value));

function money(minor: number): string {
    return settings.value === null
        ? String(minor)
        : formatMoney(
              minor,
              settings.value.currency.code,
              settings.value.currency.fraction_digits,
          );
}

function productPrice(product: CatalogProduct): string {
    if (product.price === null || settings.value === null) {
        return '';
    }

    const digits = settings.value.currency.fraction_digits;

    return formatMoney(
        parseMajor(product.price, digits) ?? 0,
        settings.value.currency.code,
        digits,
    );
}

function lineTotal(index: number): number {
    const line = state.cart[index];
    const rate =
        settings.value === null
            ? null
            : vatRateFor(settings.value.vat_rates, line.vatRateCode);

    return lineAmounts({
        unitMinor: line.priceMinor,
        quantity: line.quantity,
        basis: line.basis,
        rateBasisPoints: rate?.rate_basis_points ?? 0,
    }).gross;
}

function add(product: CatalogProduct): void {
    const manual =
        product.price === null ? prices.value[product.id] : undefined;

    unknownProduct.value = !terminal.addProduct(product, manual);

    if (!unknownProduct.value) {
        term.value = '';
    }
}

function submitSearch(): void {
    const [first] = results.value;

    if (results.value.length === 1 && first.price !== null) {
        add(first);
    }
}
</script>

<template>
    <section class="flex flex-col gap-4">
        <div class="flex flex-col gap-2">
            <label class="text-sm font-medium" for="product-search">{{
                t('pos::terminal.sale.search')
            }}</label>
            <Input
                id="product-search"
                v-model="term"
                autocomplete="off"
                :placeholder="t('pos::terminal.sale.search_placeholder')"
                @keydown.enter.prevent="submitSearch"
            />
            <p
                v-if="unknownProduct"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.sale.cannot_add') }}
            </p>
        </div>

        <p
            v-if="state.products.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('pos::terminal.sale.no_catalog') }}
        </p>

        <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="product in results"
                :key="product.id"
                class="flex flex-col gap-2 rounded-md border p-3"
            >
                <div>
                    <div class="font-medium">{{ product.name }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ product.sku }}
                    </div>
                </div>
                <div v-if="product.price !== null" class="text-sm">
                    {{ productPrice(product) }}
                </div>
                <Input
                    v-else
                    v-model="prices[product.id]"
                    inputmode="decimal"
                    :placeholder="t('pos::terminal.sale.price_placeholder')"
                />
                <Button size="sm" :disabled="!sellable" @click="add(product)">
                    {{ t('pos::terminal.sale.add') }}
                </Button>
            </li>
        </ul>

        <div class="rounded-md border">
            <h2 class="border-b px-3 py-2 font-medium">
                {{ t('pos::terminal.sale.cart') }}
            </h2>
            <p
                v-if="state.cart.length === 0"
                class="p-3 text-sm text-muted-foreground"
            >
                {{ t('pos::terminal.sale.cart_empty') }}
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="(line, index) in state.cart"
                    :key="line.key"
                    class="flex flex-wrap items-center gap-3 p-3"
                >
                    <div class="min-w-40 flex-1">
                        <div class="font-medium">{{ line.name }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ line.sku }} · {{ money(line.priceMinor) }}
                        </div>
                    </div>
                    <Input
                        :model-value="line.quantity"
                        class="w-24"
                        inputmode="decimal"
                        :aria-label="t('pos::terminal.sale.quantity')"
                        @update:model-value="
                            terminal.setQuantity(line.key, String($event))
                        "
                    />
                    <span class="w-28 text-right tabular-nums">{{
                        money(lineTotal(index))
                    }}</span>
                    <Button
                        size="sm"
                        variant="ghost"
                        @click="terminal.removeLine(line.key)"
                    >
                        {{ t('pos::terminal.sale.remove') }}
                    </Button>
                </li>
            </ul>
        </div>

        <div class="flex flex-col gap-3 rounded-md border p-3">
            <dl class="grid grid-cols-[1fr_auto] gap-1 text-sm">
                <dt>{{ t('pos::terminal.sale.total') }}</dt>
                <dd class="text-right tabular-nums">
                    {{ money(totals.gross) }}
                </dd>
                <template v-if="totals.rounding !== 0">
                    <dt>{{ t('pos::terminal.sale.rounding') }}</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(totals.rounding) }}
                    </dd>
                </template>
                <dt class="text-lg font-semibold">
                    {{ t('pos::terminal.sale.payable') }}
                </dt>
                <dd class="text-right text-lg font-semibold tabular-nums">
                    {{ money(totals.payable) }}
                </dd>
            </dl>

            <fieldset class="flex gap-4 text-sm">
                <legend class="sr-only">
                    {{ t('pos::terminal.sale.method') }}
                </legend>
                <label class="flex items-center gap-2">
                    <input v-model="state.method" type="radio" value="cash" />
                    {{ t('pos::terminal.method.cash') }}
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="state.method" type="radio" value="card" />
                    {{ t('pos::terminal.method.card') }}
                </label>
            </fieldset>

            <div v-if="settings?.receipt_email" class="flex flex-col gap-1">
                <label class="text-sm font-medium" for="receipt-email">{{
                    t(`pos::terminal.document.${kind}.email_label`)
                }}</label>
                <Input
                    id="receipt-email"
                    v-model="state.receiptEmail"
                    type="email"
                    inputmode="email"
                    autocomplete="off"
                    maxlength="190"
                    :placeholder="
                        t('pos::terminal.sale.receipt_email_placeholder')
                    "
                />
            </div>

            <div v-if="state.method === 'cash'" class="flex flex-col gap-1">
                <label class="text-sm font-medium" for="cash-received">{{
                    t('pos::terminal.sale.cash_received')
                }}</label>
                <Input
                    id="cash-received"
                    v-model="state.cashInput"
                    inputmode="decimal"
                />
                <p v-if="changeDue !== null && changeDue >= 0" class="text-sm">
                    {{
                        t('pos::terminal.sale.change', {
                            amount: money(changeDue),
                        })
                    }}
                </p>
            </div>

            <p
                v-if="state.saleProblem"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t(`pos::terminal.problem.${state.saleProblem}`) }}
            </p>

            <Button
                :disabled="!sellable || state.cart.length === 0"
                @click="terminal.completeSale()"
            >
                {{ t('pos::terminal.sale.complete') }}
            </Button>
        </div>
    </section>
</template>
