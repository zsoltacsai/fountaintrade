import type { Locale } from './i18n';

export const DISPLAY_CHANNEL = 'vendolum-pos-display';

export type DisplayStatus = 'idle' | 'cart' | 'paid';

export type DisplayLine = {
    name: string;
    quantity: string;
    total: string;
};

export type DisplayTotals = {
    payable: string | null;
    rounding: string | null;
    received: string | null;
    change: string | null;
};

export type DisplayState = {
    status: DisplayStatus;
    locale: Locale;
    lines: DisplayLine[];
    totals: DisplayTotals;
    receipt_url: string | null;
};

export type DisplayInput = {
    locale: Locale;
    format: (minor: number) => string;
    cart: { name: string; quantity: string; totalMinor: number }[];
    payableMinor: number;
    roundingMinor: number;
    receivedMinor: number | null;
    changeMinor: number | null;
    receipt: {
        lines: { name: string; quantity: string; grossMinor: number }[];
        payableMinor: number;
        roundingMinor: number;
        paidMinor: number;
        changeMinor: number;
        url: string;
    } | null;
};

const EMPTY_TOTALS: DisplayTotals = {
    payable: null,
    rounding: null,
    received: null,
    change: null,
};

export const IDLE_STATE: DisplayState = {
    status: 'idle',
    locale: 'hu',
    lines: [],
    totals: EMPTY_TOTALS,
    receipt_url: null,
};

export function buildDisplayState(input: DisplayInput): DisplayState {
    if (input.receipt !== null) {
        const receipt = input.receipt;

        return {
            status: 'paid',
            locale: input.locale,
            lines: receipt.lines.map((line) => ({
                name: line.name,
                quantity: line.quantity,
                total: input.format(line.grossMinor),
            })),
            totals: {
                payable: input.format(receipt.payableMinor),
                rounding:
                    receipt.roundingMinor === 0
                        ? null
                        : input.format(receipt.roundingMinor),
                received:
                    receipt.paidMinor === 0
                        ? null
                        : input.format(receipt.paidMinor),
                change:
                    receipt.changeMinor === 0
                        ? null
                        : input.format(receipt.changeMinor),
            },
            receipt_url: receipt.url,
        };
    }

    if (input.cart.length === 0) {
        return { ...IDLE_STATE, locale: input.locale };
    }

    return {
        status: 'cart',
        locale: input.locale,
        lines: input.cart.map((line) => ({
            name: line.name,
            quantity: line.quantity,
            total: input.format(line.totalMinor),
        })),
        totals: {
            payable: input.format(input.payableMinor),
            rounding:
                input.roundingMinor === 0
                    ? null
                    : input.format(input.roundingMinor),
            received:
                input.receivedMinor === null
                    ? null
                    : input.format(input.receivedMinor),
            change:
                input.changeMinor === null || input.changeMinor < 0
                    ? null
                    : input.format(input.changeMinor),
        },
        receipt_url: null,
    };
}

export function isDisplayState(value: unknown): value is DisplayState {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const candidate = value as Partial<DisplayState>;

    return (
        (candidate.status === 'idle' ||
            candidate.status === 'cart' ||
            candidate.status === 'paid') &&
        (candidate.locale === 'hu' || candidate.locale === 'en') &&
        Array.isArray(candidate.lines) &&
        typeof candidate.totals === 'object' &&
        candidate.totals !== null
    );
}

export type DisplayMessage =
    | { type: 'state'; state: DisplayState }
    | { type: 'hello' };

export type DisplayChannel = {
    post(state: DisplayState): void;
    hello(): void;
    listen(handler: (state: DisplayState) => void): () => void;
    onHello(handler: () => void): () => void;
    close(): void;
};

function isDisplayMessage(value: unknown): value is DisplayMessage {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const candidate = value as { type?: unknown; state?: unknown };

    return (
        candidate.type === 'hello' ||
        (candidate.type === 'state' && isDisplayState(candidate.state))
    );
}

export function openDisplayChannel(
    factory: (name: string) => BroadcastChannel | null = (name) =>
        typeof BroadcastChannel === 'undefined'
            ? null
            : new BroadcastChannel(name),
): DisplayChannel {
    const channel = factory(DISPLAY_CHANNEL);

    return {
        post(state) {
            channel?.postMessage({ type: 'state', state });
        },
        hello() {
            channel?.postMessage({ type: 'hello' });
        },
        listen(handler) {
            if (channel === null) {
                return () => undefined;
            }

            const onMessage = (event: MessageEvent): void => {
                if (
                    isDisplayMessage(event.data) &&
                    event.data.type === 'state'
                ) {
                    handler(event.data.state);
                }
            };

            channel.addEventListener('message', onMessage);

            return () => channel.removeEventListener('message', onMessage);
        },
        onHello(handler) {
            if (channel === null) {
                return () => undefined;
            }

            const onMessage = (event: MessageEvent): void => {
                if (
                    isDisplayMessage(event.data) &&
                    event.data.type === 'hello'
                ) {
                    handler();
                }
            };

            channel.addEventListener('message', onMessage);

            return () => channel.removeEventListener('message', onMessage);
        },
        close() {
            channel?.close();
        },
    };
}

export type DisplayRelayApi = {
    publish(state: DisplayState): Promise<void>;
};

export function createRelayPublisher(
    api: DisplayRelayApi,
    schedule: (callback: () => void, delay: number) => unknown = (
        callback,
        delay,
    ) => setTimeout(callback, delay),
    cancel: (handle: unknown) => void = (handle) =>
        clearTimeout(handle as ReturnType<typeof setTimeout>),
    delay = 300,
): (state: DisplayState) => void {
    let handle: unknown = null;
    let latest: DisplayState | null = null;

    return (state) => {
        latest = state;

        if (handle !== null) {
            cancel(handle);
        }

        handle = schedule(() => {
            handle = null;

            if (latest !== null) {
                void api.publish(latest).catch(() => undefined);
            }
        }, delay);
    };
}
