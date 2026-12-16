<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Minus, Plus, ShoppingCart, Trash2 } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useId,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import CustomerPicker from '@/components/pos/CustomerPicker.vue';
import SegmentedControl from '@/components/SegmentedControl.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    addProduct,
    cartIssues,
    changeQuantity,
    newCartKey,
    removeLine,
    setQuantity,
    setUnitPrice,
    toSaleLines,
} from '@/lib/posCart';
import type { Cart, TillProduct } from '@/lib/posCart';
import {
    createTillApi,
    readXsrfToken,
    requestQuote,
    scanBarcode,
} from '@/lib/posTill';
import type { Quote, ScanOutcome } from '@/lib/posTill';
import { playErrorSound, playSaleSound } from '@/lib/saleSound';
import { index as posIndex, store as storeSale } from '@/routes/pos';
import {
    barcode as barcodeLookup,
    search as productSearch,
} from '@/routes/pos/products';
import { quote as quoteSale } from '@/routes/pos';

type LocationOption = { id: number; name: string; code: string };
type CustomerOption = { id: number; name: string; email: string | null };
type PaymentMethodOption = { value: string; label: string };
type VatRateOption = { value: string; label: string };

const props = defineProps<{
    locations: LocationOption[];
    customers: CustomerOption[];
    customerQuery: string;
    customerSearchEnabled: boolean;
    paymentMethods: PaymentMethodOption[];
    vatRates: VatRateOption[];
    currency: string;
    saleSoundEnabled: boolean;
}>();

const { t } = useI18n();
const uid = useId();

const form = useForm({
    location_id: props.locations[0]?.id ?? (null as number | null),
    customer_id: null as number | null,
    payment_method: props.paymentMethods[0]?.value ?? 'cash',
    cash_received: '',
});

const cart = ref<Cart>([]);
const cartKey = ref(newCartKey());
const customerQuery = ref(props.customerQuery);
const scanInput = ref('');
const searchInput = ref('');
const searchResults = ref<TillProduct[]>([]);
const searchOpen = ref(false);
const searchActive = ref(-1);
const searchBusy = ref(false);
const scanFeedback = ref<{ kind: 'ok' | 'error'; text: string } | null>(null);
const clearArmed = ref(false);
const quote = ref<Quote | null>(null);
const quoteBusy = ref(false);
const submitIssue = ref<string | null>(null);

type InputRef = { $el: HTMLInputElement } | null;

const scanEl = ref<InputRef>(null);
const searchEl = ref<InputRef>(null);
const cashEl = ref<InputRef>(null);

const fallbackVatRate = computed(
    (): string => props.vatRates[0]?.value ?? 'standard',
);
const isCash = computed((): boolean => form.payment_method === 'cash');
const paymentOptions = computed(() =>
    props.paymentMethods.map((method) => ({
        value: method.value,
        label: method.label,
    })),
);
const issues = computed(() => cartIssues(cart.value));
const hasCart = computed((): boolean => cart.value.length > 0);
const listboxId = `${uid}-results`;

const api = createTillApi(
    (input, init) => fetch(input, init),
    { barcode: barcodeLookup.url(), search: productSearch.url() },
    () => form.location_id,
);

const fieldError = (key: string): string | undefined =>
    (form.errors as unknown as Record<string, string | undefined>)[key];

const focusScan = async (): Promise<void> => {
    await nextTick();
    scanEl.value?.$el.focus();
};

const announce = (kind: 'ok' | 'error', text: string): void => {
    scanFeedback.value = { kind, text };
};

const unitLabel = (unit: string | null): string => (unit ? ` ${unit}` : '');

let scanChain: Promise<void> = Promise.resolve();

const handleOutcome = (outcome: ScanOutcome): void => {
    switch (outcome.kind) {
        case 'added':
            cart.value = outcome.cart;
            announce(
                'ok',
                t('pos::pos.till.added', { name: outcome.product.name }),
            );
            break;
        case 'unknown':
            announce(
                'error',
                t('pos::pos.till.errors.unknown_barcode', {
                    code: outcome.code,
                }),
            );
            break;
        case 'inactive':
            announce(
                'error',
                t('pos::pos.till.errors.inactive_product', {
                    code: outcome.code,
                }),
            );
            break;
        case 'rate_limited':
            announce('error', t('pos::pos.till.errors.rate_limited'));
            break;
        case 'failed':
            announce('error', t('pos::pos.till.errors.lookup_failed'));
            break;
        case 'ignored':
            return;
    }

    if (outcome.kind !== 'added' && props.saleSoundEnabled) {
        playErrorSound();
    }
};

const submitScan = (): void => {
    const raw = scanInput.value;

    scanInput.value = '';
    clearArmed.value = false;

    if (raw.trim() === '') {
        return;
    }

    scanChain = scanChain.then(async () => {
        const outcome = await scanBarcode(
            raw,
            cart.value,
            api,
            fallbackVatRate.value,
        );

        handleOutcome(outcome);
    });
};

let clearTimer: ReturnType<typeof setTimeout> | undefined;

const clearCart = (): void => {
    cart.value = [];
    form.cash_received = '';
    form.clearErrors();
    submitIssue.value = null;
    clearArmed.value = false;
    cartKey.value = newCartKey();
    announce('ok', t('pos::pos.till.cleared'));
};

const onScanEscape = (): void => {
    if (scanInput.value !== '') {
        scanInput.value = '';

        return;
    }

    if (!hasCart.value) {
        return;
    }

    if (clearArmed.value) {
        clearCart();

        return;
    }

    clearArmed.value = true;
    clearTimeout(clearTimer);
    clearTimer = setTimeout(() => {
        clearArmed.value = false;
    }, 4000);
};

let searchTimer: ReturnType<typeof setTimeout> | undefined;
let searchSeq = 0;

watch(searchInput, (term) => {
    clearTimeout(searchTimer);

    if (term.trim().length < 2) {
        searchResults.value = [];
        searchOpen.value = false;
        searchActive.value = -1;
        searchBusy.value = false;

        return;
    }

    searchBusy.value = true;
    searchTimer = setTimeout(async () => {
        const seq = ++searchSeq;
        const found = await api.search(term.trim());

        if (seq !== searchSeq) {
            return;
        }

        searchBusy.value = false;
        searchResults.value = found ?? [];
        searchActive.value = found !== null && found.length > 0 ? 0 : -1;
        searchOpen.value = true;
    }, 180);
});

const closeSearch = (): void => {
    searchOpen.value = false;
    searchActive.value = -1;
};

const pickProduct = (product: TillProduct): void => {
    cart.value = addProduct(cart.value, product, fallbackVatRate.value);
    announce('ok', t('pos::pos.till.added', { name: product.name }));
    searchSeq++;
    searchInput.value = '';
    closeSearch();
    void focusScan();
};

const onSearchKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        searchOpen.value = searchResults.value.length > 0 || searchOpen.value;
        searchActive.value = Math.min(
            searchActive.value + 1,
            searchResults.value.length - 1,
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        searchActive.value = Math.max(searchActive.value - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        const product = searchResults.value[Math.max(searchActive.value, 0)];

        if (searchOpen.value && product !== undefined) {
            pickProduct(product);
        }
    } else if (event.key === 'Escape') {
        event.preventDefault();

        if (searchInput.value !== '' || searchOpen.value) {
            searchSeq++;
            searchInput.value = '';
            closeSearch();
        } else {
            void focusScan();
        }
    }
};

const step = (sku: string, direction: 1 | -1): void => {
    cart.value = changeQuantity(
        cart.value,
        sku,
        direction === 1 ? 1000n : -1000n,
    );
    void focusScan();
};

const remove = (sku: string): void => {
    cart.value = removeLine(cart.value, sku);
    void focusScan();
};

let quoteTimer: ReturnType<typeof setTimeout> | undefined;
let quoteController: AbortController | undefined;
let quoteSeq = 0;

const refreshQuote = async (): Promise<void> => {
    const lines = toSaleLines(cart.value);

    quoteController?.abort();

    if (lines.length === 0) {
        quote.value = null;
        quoteBusy.value = false;

        return;
    }

    quoteController = new AbortController();

    const seq = ++quoteSeq;
    const result = await requestQuote(
        (input, init) => fetch(input, init),
        quoteSale.url(),
        {
            payment_method: form.payment_method,
            cash_received:
                isCash.value && form.cash_received.trim() !== ''
                    ? form.cash_received.trim().replace(',', '.')
                    : null,
            lines,
        },
        readXsrfToken(document.cookie),
        quoteController.signal,
    );

    if (seq !== quoteSeq) {
        return;
    }

    quoteBusy.value = false;

    if (result === null) {
        announce('error', t('pos::pos.till.errors.quote_failed'));

        return;
    }

    quote.value = result;
};

watch(
    [cart, () => form.payment_method, () => form.cash_received],
    () => {
        quoteBusy.value = true;
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(() => void refreshQuote(), 150);
    },
    { deep: true },
);

const priceChanged = computed(
    (): boolean =>
        quote.value?.lines.some((line) => line.price_mismatch) ?? false,
);

const canSubmit = computed(
    (): boolean =>
        hasCart.value &&
        issues.value.length === 0 &&
        !form.processing &&
        !quoteBusy.value &&
        quote.value !== null &&
        !priceChanged.value &&
        !(isCash.value && quote.value.cash_short),
);

const issueText = (code: string, name: string): string =>
    code === 'invalid_quantity'
        ? t('pos::pos.till.errors.invalid_quantity')
        : t('pos::pos.till.errors.price_required', { name });

const submit = (): void => {
    if (form.processing) {
        return;
    }

    submitIssue.value = null;

    if (!hasCart.value) {
        submitIssue.value = t('pos::pos.till.errors.cart_empty');

        return;
    }

    if (!canSubmit.value) {
        return;
    }

    form.transform((data) => ({
        ...data,
        cash_received: isCash.value
            ? data.cash_received.trim().replace(',', '.')
            : '',
        lines: toSaleLines(cart.value),
    })).post(storeSale.url(), {
        preserveScroll: true,
        headers: { 'X-Sale-Key': cartKey.value },
        onSuccess: () => {
            if (props.saleSoundEnabled) {
                playSaleSound();
            }

            cart.value = [];
            quote.value = null;
            cartKey.value = newCartKey();
            form.reset('customer_id', 'cash_received');
            scanFeedback.value = null;
            void focusScan();
        },
    });
};

const submitCustomerSearch = (): void => {
    router.get(
        posIndex.url({
            query:
                customerQuery.value === ''
                    ? {}
                    : { customer_q: customerQuery.value },
        }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const isStrayPrintableKey = (event: KeyboardEvent): boolean => {
    if (
        event.key.length !== 1 ||
        event.key === ' ' ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey
    ) {
        return false;
    }

    const target = event.target;

    return (
        target instanceof Element &&
        target.closest('input, textarea, select, [contenteditable="true"]') ===
            null
    );
};

const onWindowKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'F2') {
        event.preventDefault();
        searchEl.value?.$el.focus();
    } else if (event.key === 'F4' && isCash.value) {
        event.preventDefault();
        cashEl.value?.$el.focus();
    } else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        submit();
    } else if (isStrayPrintableKey(event)) {
        scanEl.value?.$el.focus();
    }
};

const interactive =
    'input, select, textarea, button, a, summary, [role="option"]';

const onRootClick = (event: MouseEvent): void => {
    const target = event.target;

    if (target instanceof Element && target.closest(interactive) === null) {
        void focusScan();
    }
};

const onWindowFocus = (): void => {
    if (
        document.activeElement === document.body ||
        document.activeElement === null
    ) {
        void focusScan();
    }
};

onMounted(() => {
    window.addEventListener('keydown', onWindowKeydown);
    window.addEventListener('focus', onWindowFocus);
    void focusScan();
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onWindowKeydown);
    window.removeEventListener('focus', onWindowFocus);
    clearTimeout(searchTimer);
    clearTimeout(quoteTimer);
    clearTimeout(clearTimer);
    quoteController?.abort();
});

const lineTotal = (index: number): string =>
    quote.value?.lines[index]?.gross_total_formatted ?? '…';
</script>

<template>
    <section
        class="flex flex-col gap-4"
        data-test="barcode-till"
        :aria-label="t('pos::pos.till.title')"
        @click="onRootClick"
    >
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
            <div class="flex min-w-0 flex-col gap-4 lg:col-span-3">
                <div class="grid gap-2">
                    <Label :for="`${uid}-scan`" class="text-base">{{
                        t('pos::pos.till.scan_label')
                    }}</Label>
                    <Input
                        :id="`${uid}-scan`"
                        ref="scanEl"
                        v-model="scanInput"
                        data-test="till-scan"
                        class="h-14 text-xl"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        enterkeyhint="done"
                        :aria-describedby="`${uid}-feedback ${uid}-keys`"
                        :aria-invalid="scanFeedback?.kind === 'error'"
                        :placeholder="t('pos::pos.till.scan_placeholder')"
                        @keydown.enter.prevent="submitScan"
                        @keydown.esc.prevent="onScanEscape"
                    />
                    <div
                        :id="`${uid}-feedback`"
                        class="min-h-12"
                        aria-live="polite"
                        data-test="till-feedback"
                    >
                        <Alert
                            v-if="scanFeedback?.kind === 'error'"
                            variant="danger"
                            class="py-3 text-base font-medium"
                        >
                            <AlertDescription class="text-current">{{
                                scanFeedback.text
                            }}</AlertDescription>
                        </Alert>
                        <Alert
                            v-else-if="scanFeedback"
                            variant="success"
                            role="status"
                            class="py-2"
                        >
                            <AlertDescription class="text-current">{{
                                scanFeedback.text
                            }}</AlertDescription>
                        </Alert>
                    </div>
                </div>

                <div class="relative grid gap-2">
                    <Label :for="`${uid}-search`">{{
                        t('pos::pos.till.search_label')
                    }}</Label>
                    <Input
                        :id="`${uid}-search`"
                        ref="searchEl"
                        v-model="searchInput"
                        data-test="till-search"
                        class="h-12"
                        role="combobox"
                        autocomplete="off"
                        aria-autocomplete="list"
                        :aria-expanded="searchOpen"
                        :aria-controls="listboxId"
                        :aria-activedescendant="
                            searchActive >= 0
                                ? `${uid}-option-${searchActive}`
                                : undefined
                        "
                        :aria-busy="searchBusy"
                        :placeholder="t('pos::pos.till.search_placeholder')"
                        @keydown="onSearchKeydown"
                    />
                    <ul
                        v-show="searchOpen"
                        :id="listboxId"
                        role="listbox"
                        :aria-label="t('pos::pos.till.search_results')"
                        class="absolute top-full z-20 mt-1 max-h-80 w-full overflow-auto rounded-lg border border-border bg-popover shadow-popover"
                        data-test="till-results"
                    >
                        <li
                            v-for="(product, index) in searchResults"
                            :id="`${uid}-option-${index}`"
                            :key="product.sku"
                            role="option"
                            :aria-selected="index === searchActive"
                            class="flex min-h-12 cursor-pointer items-center justify-between gap-3 px-3 py-2 text-sm"
                            :class="index === searchActive ? 'bg-muted' : ''"
                            @mousedown.prevent
                            @click="pickProduct(product)"
                            @mouseenter="searchActive = index"
                        >
                            <span class="flex flex-col">
                                <span class="font-medium">{{
                                    product.name
                                }}</span>
                                <span class="text-xs text-muted-foreground">
                                    {{ product.sku
                                    }}{{
                                        product.barcode
                                            ? ' · ' + product.barcode
                                            : ''
                                    }}
                                    ·
                                    {{
                                        t('pos::pos.till.stock', {
                                            quantity: product.stock,
                                        })
                                    }}
                                </span>
                            </span>
                            <span class="font-medium whitespace-nowrap">{{
                                product.price_formatted ??
                                t('pos::pos.till.no_price')
                            }}</span>
                        </li>
                        <li
                            v-if="searchResults.length === 0"
                            class="px-3 py-3 text-sm text-muted-foreground"
                            role="option"
                            aria-selected="false"
                            aria-disabled="true"
                        >
                            {{ t('pos::pos.till.search_empty') }}
                        </li>
                    </ul>
                    <p
                        :id="`${uid}-keys`"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('pos::pos.till.shortcuts') }}
                    </p>
                </div>

                <div class="flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium">
                            {{ t('pos::pos.till.cart') }}
                            <span class="font-normal text-muted-foreground">
                                ({{
                                    t('pos::pos.till.items', {
                                        count: cart.length,
                                    })
                                }})
                            </span>
                        </h3>
                        <Button
                            type="button"
                            variant="ghost"
                            size="lg"
                            :disabled="!hasCart"
                            data-test="till-clear"
                            @click="
                                clearCart();
                                focusScan();
                            "
                        >
                            <Trash2 class="size-4" />
                            {{ t('pos::pos.till.clear') }}
                        </Button>
                    </div>
                    <Alert v-if="clearArmed" variant="warning" role="status">
                        <AlertDescription class="text-current">{{
                            t('pos::pos.till.clear_armed')
                        }}</AlertDescription>
                    </Alert>

                    <div
                        class="overflow-x-auto rounded-xl border border-border bg-card shadow-card"
                    >
                        <table
                            class="w-full border-collapse text-sm"
                            data-test="till-cart"
                        >
                            <caption class="sr-only">
                                {{ t('pos::pos.till.cart') }}
                            </caption>
                            <thead
                                class="bg-muted text-left text-muted-foreground"
                            >
                                <tr>
                                    <th scope="col" class="p-3 font-medium">
                                        {{ t('pos::pos.till.product') }}
                                    </th>
                                    <th scope="col" class="p-3 font-medium">
                                        {{ t('pos::pos.till.quantity') }}
                                    </th>
                                    <th
                                        scope="col"
                                        class="p-3 text-right font-medium"
                                    >
                                        {{ t('pos::pos.till.line_total') }}
                                    </th>
                                    <th scope="col" class="p-3"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(line, index) in cart"
                                    :key="line.sku"
                                    class="border-t border-border align-top"
                                    data-test="till-line"
                                >
                                    <td class="p-3">
                                        <div class="font-medium">
                                            {{ line.name }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ line.sku }}
                                            <template v-if="line.price_known">
                                                · {{ line.price_label }}
                                            </template>
                                            ·
                                            {{
                                                t('pos::pos.till.stock', {
                                                    quantity: line.stock,
                                                })
                                            }}
                                        </div>
                                        <div
                                            v-if="!line.price_known"
                                            class="mt-2 flex items-center gap-2"
                                        >
                                            <Label
                                                class="sr-only"
                                                :for="`${uid}-price-${index}`"
                                                >{{
                                                    t(
                                                        'pos::pos.till.price_for',
                                                        { name: line.name },
                                                    )
                                                }}</Label
                                            >
                                            <Input
                                                :id="`${uid}-price-${index}`"
                                                class="h-11 w-32"
                                                inputmode="decimal"
                                                :model-value="line.unit_price"
                                                :placeholder="
                                                    t(
                                                        'pos::pos.till.unit_price',
                                                    )
                                                "
                                                @update:model-value="
                                                    cart = setUnitPrice(
                                                        cart,
                                                        line.sku,
                                                        String($event),
                                                    )
                                                "
                                            />
                                            <select
                                                :aria-label="
                                                    t(
                                                        'pos::pos.form.price_basis',
                                                    )
                                                "
                                                class="h-11 rounded-md border border-input bg-background px-2 text-sm"
                                                :value="line.price_basis"
                                                @change="
                                                    cart = cart.map((item) =>
                                                        item.sku === line.sku
                                                            ? {
                                                                  ...item,
                                                                  price_basis:
                                                                      (
                                                                          $event.target as HTMLSelectElement
                                                                      )
                                                                          .value ===
                                                                      'gross'
                                                                          ? 'gross'
                                                                          : 'net',
                                                              }
                                                            : item,
                                                    )
                                                "
                                            >
                                                <option value="net">
                                                    {{
                                                        t(
                                                            'pos::pos.form.price_basis_net',
                                                        )
                                                    }}
                                                </option>
                                                <option value="gross">
                                                    {{
                                                        t(
                                                            'pos::pos.form.price_basis_gross',
                                                        )
                                                    }}
                                                </option>
                                            </select>
                                        </div>
                                        <InputError
                                            :message="
                                                fieldError(
                                                    'lines.' +
                                                        index +
                                                        '.unit_price',
                                                )
                                            "
                                        />
                                    </td>
                                    <td class="p-3">
                                        <div class="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-lg"
                                                :aria-label="
                                                    t(
                                                        'pos::pos.till.decrease',
                                                        { name: line.name },
                                                    )
                                                "
                                                @click="step(line.sku, -1)"
                                            >
                                                <Minus class="size-4" />
                                            </Button>
                                            <Input
                                                class="h-11 w-20 text-center"
                                                inputmode="decimal"
                                                data-test="till-qty"
                                                :aria-label="
                                                    t(
                                                        'pos::pos.till.quantity_for',
                                                        { name: line.name },
                                                    )
                                                "
                                                :aria-invalid="
                                                    issues.some(
                                                        (issue) =>
                                                            issue.sku ===
                                                                line.sku &&
                                                            issue.code ===
                                                                'invalid_quantity',
                                                    )
                                                "
                                                :model-value="line.quantity"
                                                @update:model-value="
                                                    cart = setQuantity(
                                                        cart,
                                                        line.sku,
                                                        String($event),
                                                    )
                                                "
                                                @keydown.enter.prevent="
                                                    focusScan
                                                "
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-lg"
                                                :aria-label="
                                                    t(
                                                        'pos::pos.till.increase',
                                                        { name: line.name },
                                                    )
                                                "
                                                @click="step(line.sku, 1)"
                                            >
                                                <Plus class="size-4" />
                                            </Button>
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >{{
                                                    unitLabel(line.unit).trim()
                                                }}</span
                                            >
                                        </div>
                                        <p
                                            v-for="issue in issues.filter(
                                                (entry) =>
                                                    entry.sku === line.sku,
                                            )"
                                            :key="issue.code"
                                            class="mt-1 text-xs text-danger-soft-foreground"
                                            role="alert"
                                        >
                                            {{
                                                issueText(issue.code, line.name)
                                            }}
                                        </p>
                                        <InputError
                                            :message="
                                                fieldError(
                                                    'lines.' +
                                                        index +
                                                        '.quantity',
                                                )
                                            "
                                        />
                                    </td>
                                    <td
                                        class="p-3 text-right font-medium whitespace-nowrap"
                                    >
                                        {{ lineTotal(index) }}
                                    </td>
                                    <td class="p-3 text-right">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-lg"
                                            :aria-label="
                                                t('pos::pos.till.remove', {
                                                    name: line.name,
                                                })
                                            "
                                            @click="remove(line.sku)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </td>
                                </tr>
                                <tr v-if="!hasCart">
                                    <td
                                        colspan="4"
                                        class="p-6 text-center text-muted-foreground"
                                    >
                                        {{ t('pos::pos.till.cart_empty') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <InputError :message="fieldError('lines')" />
                </div>
            </div>

            <aside
                class="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-card lg:col-span-2"
                :aria-label="t('pos::pos.totals.gross')"
            >
                <div v-if="locations.length > 1" class="grid gap-2">
                    <Label :for="`${uid}-location`">{{
                        t('pos::pos.form.location')
                    }}</Label>
                    <select
                        :id="`${uid}-location`"
                        v-model="form.location_id"
                        class="h-11 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }} ({{ location.code }})
                        </option>
                    </select>
                    <InputError :message="form.errors.location_id" />
                </div>

                <div class="grid gap-2">
                    <span class="text-sm font-medium">{{
                        t('pos::pos.form.payment_method')
                    }}</span>
                    <SegmentedControl
                        v-model="form.payment_method"
                        :options="paymentOptions"
                        :label="t('pos::pos.form.payment_method')"
                        size="lg"
                        data-test="till-method"
                    />
                    <InputError :message="form.errors.payment_method" />
                </div>

                <dl
                    class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm"
                    data-test="till-totals"
                >
                    <dt class="text-muted-foreground">
                        {{ t('pos::pos.till.net') }}
                    </dt>
                    <dd class="text-right">
                        {{ quote?.net_total_formatted ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">
                        {{ t('pos::pos.till.vat') }}
                    </dt>
                    <dd class="text-right">
                        {{ quote?.vat_total_formatted ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">
                        {{ t('pos::pos.till.gross') }}
                    </dt>
                    <dd class="text-right">
                        {{ quote?.gross_total_formatted ?? '—' }}
                    </dd>
                    <template v-if="quote && quote.rounding_total !== 0">
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.till.rounding') }}
                        </dt>
                        <dd class="text-right">
                            {{ quote.rounding_total_formatted }}
                        </dd>
                    </template>
                    <dt class="pt-2 text-lg font-semibold">
                        {{ t('pos::pos.till.payable') }}
                    </dt>
                    <dd
                        class="pt-2 text-right text-2xl font-bold"
                        data-test="till-payable"
                        aria-live="polite"
                    >
                        {{ quote?.payable_total_formatted ?? '—' }}
                    </dd>
                </dl>

                <div
                    v-if="quote && quote.vat_breakdown.length > 0"
                    class="text-xs"
                >
                    <h4 class="mb-1 font-medium">
                        {{ t('pos::pos.till.vat_breakdown') }}
                    </h4>
                    <ul class="flex flex-col gap-0.5 text-muted-foreground">
                        <li
                            v-for="row in quote.vat_breakdown"
                            :key="row.vat_rate_code"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ row.rate_basis_points / 100 }}%</span>
                            <span
                                >{{ row.net_total_formatted }} +
                                {{ row.vat_total_formatted }}</span
                            >
                        </li>
                    </ul>
                </div>

                <div v-if="isCash" class="grid gap-2">
                    <Label :for="`${uid}-cash`">{{
                        t('pos::pos.till.cash_received')
                    }}</Label>
                    <Input
                        :id="`${uid}-cash`"
                        ref="cashEl"
                        v-model="form.cash_received"
                        data-test="till-cash"
                        class="h-12 text-lg"
                        inputmode="decimal"
                        :placeholder="'0 ' + currency"
                        @keydown.enter.prevent="submit"
                        @keydown.esc.prevent="focusScan"
                    />
                    <InputError :message="form.errors.cash_received" />
                    <p
                        v-if="
                            quote &&
                            form.cash_received.trim() !== '' &&
                            !quote.cash_short
                        "
                        class="text-lg font-semibold text-success-soft-foreground"
                        data-test="till-change"
                        aria-live="polite"
                    >
                        {{ t('pos::pos.till.change') }}:
                        {{ quote.change_total_formatted }}
                    </p>
                    <p
                        v-else-if="
                            quote &&
                            form.cash_received.trim() !== '' &&
                            quote.cash_short
                        "
                        class="text-sm text-danger-soft-foreground"
                        role="alert"
                    >
                        {{ t('pos::pos.till.cash_short') }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label :for="`${uid}-customer-search`">{{
                        t('pos::pos.form.customer')
                    }}</Label>
                    <CustomerPicker
                        v-if="customerSearchEnabled"
                        v-model="form.customer_id"
                        :input-id="`${uid}-customer-search`"
                        input-class="h-11"
                    />
                    <template v-else>
                        <div class="flex gap-2">
                            <Input
                                :id="`${uid}-customer-search`"
                                v-model="customerQuery"
                                class="h-11"
                                :placeholder="
                                    t('pos::pos.form.customer_search')
                                "
                                @keydown.enter.prevent="submitCustomerSearch"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="lg"
                                @click="submitCustomerSearch"
                            >
                                {{ t('pos::pos.form.search') }}
                            </Button>
                        </div>
                        <select
                            v-model="form.customer_id"
                            :aria-label="t('pos::pos.form.customer')"
                            class="h-11 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option :value="null">
                                {{ t('pos::pos.form.customer_none') }}
                            </option>
                            <option
                                v-for="customer in customers"
                                :key="customer.id"
                                :value="customer.id"
                            >
                                {{ customer.name
                                }}{{
                                    customer.email ? ' — ' + customer.email : ''
                                }}
                            </option>
                        </select>
                    </template>
                    <InputError :message="form.errors.customer_id" />
                </div>

                <p
                    v-if="quoteBusy && hasCart"
                    class="text-xs text-muted-foreground"
                    role="status"
                >
                    {{ t('pos::pos.till.updating') }}
                </p>
                <Alert v-if="priceChanged" variant="warning" role="status">
                    <AlertDescription class="text-current">{{
                        t('pos::pos.till.errors.price_changed')
                    }}</AlertDescription>
                </Alert>
                <InputError :message="submitIssue ?? undefined" />
                <InputError :message="fieldError('sale')" />

                <Button
                    type="button"
                    size="xl"
                    data-test="till-pay"
                    :disabled="!canSubmit"
                    @click="submit"
                >
                    <Spinner v-if="form.processing" />
                    <ShoppingCart class="size-5" />
                    {{ t('pos::pos.till.pay') }}
                </Button>
            </aside>
        </div>
    </section>
</template>
