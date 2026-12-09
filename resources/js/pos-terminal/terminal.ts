import { computed, reactive } from 'vue';
import { ApiError, createApi } from './api';
import type { ApiFailure, TerminalApi } from './api';
import { canonicalBarcode, sameBarcode } from './barcode';
import { canSell, lockState, windowMs } from './clock';
import type { Contact } from './clock';
import {
    buildReturn,
    buildSale,
    hasReturnable,
    lineFromProduct,
    returnableMilli,
    returnProblem,
} from './documents';
import type { CartLine } from './documents';
import { openStorage } from './idb';
import { applyPairing } from './pairing';
import {
    cartTotals,
    normalizeQuantity,
    parseMajor,
    parseQuantityMilli,
} from './money';
import type { PaymentMethod } from './money';
import { randomToken, randomUuid } from './random';
import type { TerminalStorage } from './storage';
import { flushQueue, syncCatalog } from './sync';
import type {
    CatalogProduct,
    CatalogSettings,
    Credentials,
    ReturnDocument,
    ReturnType,
    SaleDocument,
    TerminalDocument,
} from './types';
import { playSaleSound } from '@/lib/saleSound';
import type { DisplayState } from './display';
import { detectLocale, setLocale } from './i18n';
import type { Locale } from './i18n';

const SYNC_INTERVAL_MS = 30_000;
const TICK_MS = 15_000;
const KEEP_SYNCED_DAYS = 30;

export type Network = 'unknown' | 'online' | 'offline';

export type SaleProblem =
    | 'locked'
    | 'empty'
    | 'cash_short'
    | 'cash_invalid'
    | 'email_invalid'
    | 'quantity';

type State = {
    ready: boolean;
    credentials: Credentials | null;
    settings: CatalogSettings | null;
    products: CatalogProduct[];
    documents: TerminalDocument[];
    contact: Contact | null;
    now: number;
    network: Network;
    syncing: boolean;
    failure: ApiFailure | null;
    cart: CartLine[];
    method: PaymentMethod;
    cashInput: string;
    receiptEmail: string;
    saleProblem: SaleProblem | null;
    receipt: SaleDocument | null;
    storageError: boolean;
};

const state = reactive<State>({
    ready: false,
    credentials: null,
    settings: null,
    products: [],
    documents: [],
    contact: null,
    now: Date.now(),
    network: 'unknown',
    syncing: false,
    failure: null,
    cart: [],
    method: 'cash',
    cashInput: '',
    receiptEmail: '',
    saleProblem: null,
    receipt: null,
    storageError: false,
});

let storage: TerminalStorage | null = null;
let api: TerminalApi | null = null;
let running = false;

function requireStorage(): TerminalStorage {
    if (storage === null) {
        throw new Error('The terminal storage is not open.');
    }

    return storage;
}

async function reloadDocuments(): Promise<void> {
    state.documents = (await requireStorage().allDocuments()).sort(
        (a, b) => b.device_sequence - a.device_sequence,
    );
}

async function touch(serverTime: string): Promise<void> {
    const parsed = Date.parse(serverTime);

    if (Number.isNaN(parsed)) {
        return;
    }

    state.contact = { serverMs: parsed, deviceMs: Date.now() };
    await requireStorage().setMeta('contact', state.contact);
}

function noteResult(failure: ApiError | null): void {
    if (failure === null) {
        state.network = 'online';
        state.failure = null;

        return;
    }

    state.network = failure.failure === 'network' ? 'offline' : 'online';
    state.failure = failure.failure === 'network' ? null : failure.failure;
}

async function sync(): Promise<void> {
    if (running || state.credentials === null || api === null) {
        return;
    }

    running = true;
    state.syncing = true;

    try {
        const dependencies = { storage: requireStorage(), api, touch };
        const queue = await flushQueue(dependencies);

        await reloadDocuments();

        if (queue.failure !== null) {
            noteResult(queue.failure);

            return;
        }

        const catalog = await syncCatalog(dependencies);

        noteResult(catalog.failure);

        if (catalog.failure === null) {
            state.products = await requireStorage().allProducts();
            state.settings =
                (await requireStorage().getMeta('settings')) ?? state.settings;
            const pruned = await requireStorage().pruneDocuments(
                new Date(
                    Date.now() - KEEP_SYNCED_DAYS * 86_400_000,
                ).toISOString(),
            );

            if (pruned > 0) {
                await reloadDocuments();
            }
        }
    } finally {
        running = false;
        state.syncing = false;
    }
}

function schedule(): void {
    window.setInterval(() => {
        state.now = Date.now();
    }, TICK_MS);
    window.setInterval(() => {
        if (
            document.visibilityState === 'visible' &&
            state.credentials !== null
        ) {
            void sync();
        }
    }, SYNC_INTERVAL_MS);
    window.addEventListener('online', () => void sync());
    window.addEventListener('offline', () => {
        state.network = 'offline';
    });
    document.addEventListener('visibilitychange', () => {
        state.now = Date.now();

        if (document.visibilityState === 'visible') {
            void sync();
        }
    });
}

async function start(): Promise<void> {
    try {
        storage = await openStorage();
    } catch {
        state.storageError = true;
        await setLocale(detectLocale());
        state.ready = true;

        return;
    }

    const stored = requireStorage();

    await setLocale(detectLocale(await stored.getMeta('locale')));
    state.credentials = (await stored.getMeta('credentials')) ?? null;
    state.settings = (await stored.getMeta('settings')) ?? null;
    state.contact = (await stored.getMeta('contact')) ?? null;
    state.products = await stored.allProducts();
    await reloadDocuments();
    api = createApi(() => state.credentials?.token ?? null);
    state.network = navigator.onLine ? 'unknown' : 'offline';
    state.ready = true;
    schedule();

    if (state.credentials !== null) {
        void sync();
    }
}

export type PairError =
    | 'invalid_code'
    | 'disabled'
    | 'throttled'
    | 'network'
    | 'server'
    | 'other_device_pending';

async function pair(code: string): Promise<PairError | null> {
    if (api === null) {
        return 'server';
    }

    try {
        const response = await api.pair(code.trim().toUpperCase());

        if (
            response.status !== 201 ||
            !response.body.token ||
            !response.body.device
        ) {
            return 'invalid_code';
        }

        const outcome = await applyPairing(
            requireStorage(),
            response.body.token,
            response.body.device,
        );

        if (outcome.kind === 'other_device_pending') {
            return 'other_device_pending';
        }

        if (outcome.reset) {
            state.documents = [];
            state.products = [];
            state.settings = null;
        }

        state.credentials = outcome.credentials;

        if (response.body.server_time) {
            await touch(response.body.server_time);
        }

        state.failure = null;
        state.network = 'online';
        void sync();

        return null;
    } catch (error) {
        if (error instanceof ApiError) {
            return error.failure === 'network'
                ? 'network'
                : error.failure === 'disabled'
                  ? 'disabled'
                  : error.failure === 'throttled'
                    ? 'throttled'
                    : 'server';
        }

        throw error;
    }
}

function search(term: string, limit = 24): CatalogProduct[] {
    const needle = term.trim().toLowerCase();

    if (needle === '') {
        return state.products.slice(0, limit);
    }

    const scanned = canonicalBarcode(needle) !== null;
    const exact = state.products.find(
        (product) =>
            product.sku.toLowerCase() === needle ||
            product.barcodes.some(
                (code) =>
                    code.toLowerCase() === needle ||
                    (scanned && sameBarcode(code, needle)),
            ),
    );

    if (exact) {
        return [exact];
    }

    return state.products
        .filter(
            (product) =>
                product.name.toLowerCase().includes(needle) ||
                product.sku.toLowerCase().includes(needle),
        )
        .slice(0, limit);
}

function addProduct(product: CatalogProduct, manualPrice?: string): boolean {
    const settings = state.settings;

    if (settings === null) {
        return false;
    }

    const digits = settings.currency.fraction_digits;
    const priceMinor =
        manualPrice !== undefined
            ? parseMajor(manualPrice, digits)
            : product.price === null
              ? null
              : parseMajor(product.price, digits);
    const basis = product.price_basis ?? 'gross';
    const existing = state.cart.find(
        (line) =>
            line.productId === product.id && line.priceMinor === priceMinor,
    );

    if (existing) {
        existing.quantity =
            normalizeQuantity(String(Number(existing.quantity) + 1)) ??
            existing.quantity;
        state.saleProblem = null;

        return true;
    }

    const line = lineFromProduct(
        product,
        settings,
        randomUuid(),
        priceMinor,
        basis,
    );

    if (line === null) {
        return false;
    }

    state.cart.push(line);
    state.saleProblem = null;

    return true;
}

function removeLine(key: string): void {
    state.cart = state.cart.filter((line) => line.key !== key);
}

function setQuantity(key: string, quantity: string): void {
    const line = state.cart.find((candidate) => candidate.key === key);

    if (line) {
        line.quantity = quantity;
    }
}

const totals = computed(() => {
    const settings = state.settings;

    if (settings === null) {
        return { net: 0, vat: 0, gross: 0, rounding: 0, payable: 0 };
    }

    return cartTotals(
        state.cart.map((line) => ({
            unitMinor: line.priceMinor,
            quantity: line.quantity,
            basis: line.basis,
            rateBasisPoints:
                settings.vat_rates.find(
                    (rate) => rate.code === line.vatRateCode,
                )?.rate_basis_points ?? 0,
        })),
        settings.currency.code,
        state.method,
    );
});

const lock = computed(() =>
    lockState(
        state.contact,
        state.now,
        windowMs(state.credentials?.device.window_hours),
    ),
);

const windowHours = computed(
    () => state.credentials?.device.window_hours ?? 12,
);

const changeDue = computed(() => {
    const settings = state.settings;

    if (settings === null || state.method !== 'cash') {
        return null;
    }

    const received = parseMajor(
        state.cashInput,
        settings.currency.fraction_digits,
    );

    return received === null ? null : received - totals.value.payable;
});

function looksLikeEmail(value: string): boolean {
    const parts = value.split('@');

    return (
        value.length <= 190 &&
        parts.length === 2 &&
        parts[0].length > 0 &&
        parts[1].includes('.') &&
        !value.includes(' ')
    );
}

async function completeSale(): Promise<SaleDocument | null> {
    const settings = state.settings;
    const credentials = state.credentials;

    state.now = Date.now();

    if (settings === null || credentials === null) {
        return null;
    }

    if (!canSell(lock.value)) {
        state.saleProblem = 'locked';

        return null;
    }

    if (state.cart.length === 0) {
        state.saleProblem = 'empty';

        return null;
    }

    if (state.cart.some((line) => parseQuantityMilli(line.quantity) === null)) {
        state.saleProblem = 'quantity';

        return null;
    }

    let cashReceivedMinor: number | null = null;

    if (state.method === 'cash') {
        cashReceivedMinor = parseMajor(
            state.cashInput,
            settings.currency.fraction_digits,
        );

        if (cashReceivedMinor === null) {
            state.saleProblem = 'cash_invalid';

            return null;
        }

        if (cashReceivedMinor < totals.value.payable) {
            state.saleProblem = 'cash_short';

            return null;
        }
    }

    const receiptEmail = state.receiptEmail.trim();

    if (receiptEmail !== '' && !looksLikeEmail(receiptEmail)) {
        state.saleProblem = 'email_invalid';

        return null;
    }

    const uuid = randomUuid();
    const token = randomToken();
    const at = new Date();
    const cart = state.cart.map((line) => ({ ...line }));
    const method = state.method;
    const document = (await requireStorage().commitDocument((counters) =>
        buildSale({
            uuid,
            token,
            at,
            counters,
            device: credentials.device,
            settings,
            cart,
            method,
            cashReceivedMinor,
            note: null,
            receiptEmail: receiptEmail === '' ? null : receiptEmail,
        }),
    )) as SaleDocument;

    state.cart = [];
    state.cashInput = '';
    state.receiptEmail = '';
    state.saleProblem = null;
    state.receipt = document;
    await reloadDocuments();

    if (settings.sale_sound) {
        playSaleSound();
    }

    void sync();

    return document;
}

function salesWithReturns(): {
    sales: SaleDocument[];
    returns: ReturnDocument[];
} {
    return {
        sales: state.documents.filter(
            (document): document is SaleDocument => document.kind === 'sale',
        ),
        returns: state.documents.filter(
            (document): document is ReturnDocument =>
                document.kind === 'return',
        ),
    };
}

function remainingFor(sale: SaleDocument): Map<number, bigint> {
    return returnableMilli(sale, salesWithReturns().returns);
}

function canReturn(sale: SaleDocument): boolean {
    return (
        (sale.status === 'pending' || sale.status === 'synced') &&
        hasReturnable(sale, salesWithReturns().returns)
    );
}

async function createReturn(
    sale: SaleDocument,
    type: ReturnType,
    quantities: Map<number, string>,
    refundMethod: PaymentMethod,
    reason: string,
): Promise<'ok' | 'locked' | 'empty' | 'invalid' | 'too_much'> {
    const credentials = state.credentials;

    state.now = Date.now();

    if (credentials === null) {
        return 'invalid';
    }

    if (!canSell(lock.value)) {
        return 'locked';
    }

    const remaining = remainingFor(sale);

    if (type === 'partial') {
        const problem = returnProblem(sale, quantities, remaining);

        if (problem !== null) {
            return problem;
        }
    } else if (![...remaining.values()].some((value) => value > 0n)) {
        return 'empty';
    }

    const uuid = randomUuid();
    const at = new Date();

    await requireStorage().commitDocument((counters) =>
        buildReturn({
            uuid,
            at,
            counters,
            device: credentials.device,
            sale,
            type,
            quantities,
            refundMethod,
            reason: reason.trim() === '' ? null : reason.trim(),
            remaining,
        }),
    );
    await reloadDocuments();
    void sync();

    return 'ok';
}

async function displayPairingCode(): Promise<{
    code: string;
    expires_in_minutes: number;
} | null> {
    if (api === null) {
        return null;
    }

    try {
        return await api.displayPairingCode();
    } catch {
        return null;
    }
}

async function publishDisplay(display: DisplayState): Promise<void> {
    if (api !== null && state.network !== 'offline') {
        await api.publishDisplay(display);
    }
}

function counting() {
    return { api, storage };
}

async function changeLocale(code: Locale): Promise<void> {
    await setLocale(code);
    await requireStorage().setMeta('locale', code);
}

export function useTerminal() {
    return {
        state,
        totals,
        lock,
        windowHours,
        changeDue,
        start,
        pair,
        sync,
        search,
        addProduct,
        removeLine,
        setQuantity,
        completeSale,
        createReturn,
        canReturn,
        remainingFor,
        changeLocale,
        displayPairingCode,
        publishDisplay,
        counting,
    };
}
