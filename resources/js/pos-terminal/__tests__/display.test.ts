import { describe, expect, it, vi } from 'vite-plus/test';
import {
    buildDisplayState,
    createRelayPublisher,
    IDLE_STATE,
    isDisplayState,
    openDisplayChannel,
} from '../display';
import type { DisplayInput } from '../display';

const format = (minor: number): string => `${minor} Ft`;

function input(overrides: Partial<DisplayInput> = {}): DisplayInput {
    return {
        locale: 'hu',
        format,
        cart: [],
        payableMinor: 0,
        roundingMinor: 0,
        receivedMinor: null,
        changeMinor: null,
        receipt: null,
        ...overrides,
    };
}

describe('buildDisplayState', () => {
    it('is idle without items and keeps the locale', () => {
        const state = buildDisplayState(input({ locale: 'en' }));

        expect(state.status).toBe('idle');
        expect(state.locale).toBe('en');
        expect(state.lines).toEqual([]);
    });

    it('shows the cart with formatted line totals and the payable amount', () => {
        const state = buildDisplayState(
            input({
                cart: [{ name: 'Coffee', quantity: '2', totalMinor: 1000 }],
                payableMinor: 1000,
                roundingMinor: -2,
                receivedMinor: 2000,
                changeMinor: 1000,
            }),
        );

        expect(state.status).toBe('cart');
        expect(state.lines).toEqual([
            { name: 'Coffee', quantity: '2', total: '1000 Ft' },
        ]);
        expect(state.totals).toEqual({
            payable: '1000 Ft',
            rounding: '-2 Ft',
            received: '2000 Ft',
            change: '1000 Ft',
        });
        expect(state.receipt_url).toBeNull();
    });

    it('hides a zero rounding and a negative change', () => {
        const state = buildDisplayState(
            input({
                cart: [{ name: 'Tea', quantity: '1', totalMinor: 500 }],
                payableMinor: 500,
                receivedMinor: 300,
                changeMinor: -200,
            }),
        );

        expect(state.totals.rounding).toBeNull();
        expect(state.totals.change).toBeNull();
        expect(state.totals.received).toBe('300 Ft');
    });

    it('turns a finished sale into the paid state with the receipt link', () => {
        const state = buildDisplayState(
            input({
                cart: [{ name: 'Ignored', quantity: '1', totalMinor: 1 }],
                receipt: {
                    lines: [{ name: 'Coffee', quantity: '1', grossMinor: 500 }],
                    payableMinor: 500,
                    roundingMinor: 0,
                    paidMinor: 1000,
                    changeMinor: 500,
                    url: 'https://shop.test/receipt/abc',
                },
            }),
        );

        expect(state.status).toBe('paid');
        expect(state.lines).toHaveLength(1);
        expect(state.lines[0].name).toBe('Coffee');
        expect(state.totals.change).toBe('500 Ft');
        expect(state.receipt_url).toBe('https://shop.test/receipt/abc');
    });
});

describe('isDisplayState', () => {
    it('accepts a built state and rejects anything else', () => {
        expect(isDisplayState(IDLE_STATE)).toBe(true);
        expect(isDisplayState(null)).toBe(false);
        expect(isDisplayState({ status: 'cart' })).toBe(false);
        expect(isDisplayState({ ...IDLE_STATE, status: 'bogus' })).toBe(false);
    });
});

describe('openDisplayChannel', () => {
    class FakeChannel {
        static readonly channels: FakeChannel[] = [];
        readonly listeners = new Set<(event: MessageEvent) => void>();
        closed = false;

        constructor(readonly name: string) {
            FakeChannel.channels.push(this);
        }

        postMessage(data: unknown): void {
            for (const channel of FakeChannel.channels) {
                if (channel !== this && channel.name === this.name) {
                    channel.listeners.forEach((listener) =>
                        listener({ data } as MessageEvent),
                    );
                }
            }
        }

        addEventListener(_: string, listener: (event: MessageEvent) => void) {
            this.listeners.add(listener);
        }

        removeEventListener(
            _: string,
            listener: (event: MessageEvent) => void,
        ) {
            this.listeners.delete(listener);
        }

        close(): void {
            this.closed = true;
        }
    }

    const factory = (name: string) =>
        new FakeChannel(name) as unknown as BroadcastChannel;

    it('delivers states from the till to the display and answers a hello', () => {
        const till = openDisplayChannel(factory);
        const screen = openDisplayChannel(factory);
        const received: string[] = [];
        const hellos = vi.fn();

        screen.listen((state) => received.push(state.status));
        till.onHello(hellos);

        till.post({ ...IDLE_STATE, status: 'cart' });
        screen.hello();

        expect(received).toEqual(['cart']);
        expect(hellos).toHaveBeenCalledTimes(1);
    });

    it('ignores malformed messages and works without BroadcastChannel', () => {
        const screen = openDisplayChannel(factory);
        const received = vi.fn();

        screen.listen(received);
        FakeChannel.channels[FakeChannel.channels.length - 1].postMessage({
            type: 'state',
            state: { nope: true },
        });

        const silent = openDisplayChannel(() => null);

        silent.post(IDLE_STATE);
        silent.hello();
        silent.listen(received)();
        silent.close();

        expect(received).not.toHaveBeenCalled();
    });
});

describe('createRelayPublisher', () => {
    it('debounces to the latest state', async () => {
        const published: string[] = [];
        const timers: (() => void)[] = [];
        const publish = createRelayPublisher(
            {
                publish: (state) => {
                    published.push(state.status);

                    return Promise.resolve();
                },
            },
            (callback) => {
                timers.push(callback);

                return timers.length;
            },
            () => {
                timers.length = 0;
            },
        );

        publish({ ...IDLE_STATE, status: 'cart' });
        publish({ ...IDLE_STATE, status: 'paid' });
        timers[0]();
        await Promise.resolve();

        expect(published).toEqual(['paid']);
    });

    it('swallows relay failures', async () => {
        const timers: (() => void)[] = [];
        const publish = createRelayPublisher(
            { publish: () => Promise.reject(new Error('down')) },
            (callback) => {
                timers.push(callback);

                return 1;
            },
            () => undefined,
        );

        publish(IDLE_STATE);
        timers[0]();
        await Promise.resolve();

        expect(timers).toHaveLength(1);
    });
});
