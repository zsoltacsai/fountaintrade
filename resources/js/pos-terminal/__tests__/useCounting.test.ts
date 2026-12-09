import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { ApiError } from '../api';
import type { CountsResponse, StockTakeResponse } from '../api';
import type { CountState } from '../count';
import { useCounting } from '../useCounting';

const terminal = vi.hoisted(() => ({
    current: null as unknown,
}));

vi.mock('../terminal', () => ({
    useTerminal: () => terminal.current,
}));

type StockTake = NonNullable<StockTakeResponse['stock_take']>;
type ErrorClass = typeof ApiError;

const products = [
    { id: 1, sku: 'A-1', name: 'Apple', barcodes: ['111'], active: true },
    { id: 2, sku: 'B-2', name: 'Bread', barcodes: ['222'], active: true },
];

function stockTake(id: number, counted: StockTake['counted'] = []): StockTake {
    return { id, note: null, opened_at: '2026-12-09T08:00:00+00:00', counted };
}

type Options = {
    stored?: CountState | null;
    stockTake?: (error: ErrorClass) => Promise<StockTakeResponse>;
    submit?: (error: ErrorClass) => Promise<CountsResponse>;
};

function harness(options: Options) {
    const setMeta = vi.fn().mockResolvedValue(undefined);
    const api = {
        stockTake: () =>
            options.stockTake?.(ApiError) ??
            Promise.resolve({ stock_take: stockTake(7) }),
        submitCounts: vi.fn(
            () =>
                options.submit?.(ApiError) ??
                Promise.resolve({ status: 'ok', results: [] }),
        ),
    };
    const storage = {
        getMeta: vi.fn().mockResolvedValue(options.stored ?? null),
        setMeta,
    };

    terminal.current = {
        state: { products },
        counting: () => ({ api, storage }),
    };

    return { counting: useCounting(), api, setMeta };
}

describe('useCounting', () => {
    beforeEach(() => {
        Object.assign(useCounting().view, {
            stockTakeId: null,
            note: null,
            items: {},
            sentAt: null,
            status: 'idle',
            unknownCode: null,
            failedItems: 0,
            staleItems: 0,
        });
    });

    it('loads the open stock take with the lines already counted', async () => {
        const { counting } = harness({
            stockTake: () =>
                Promise.resolve({
                    stock_take: stockTake(7, [
                        { product_id: 1, quantity: '4' },
                    ]),
                }),
        });

        await counting.load();

        expect(counting.view.status).toBe('ready');
        expect(counting.view.stockTakeId).toBe(7);
        expect(counting.view.items).toEqual({ '1': '4' });
    });

    it('keeps the stored count when the stock take is the same', async () => {
        const { counting } = harness({
            stored: { stockTakeId: 7, items: { '2': '3' }, sentAt: null },
        });

        await counting.load();

        expect(counting.view.status).toBe('ready');
        expect(counting.view.items).toEqual({ '2': '3' });
    });

    it('falls back to the stored count when offline', async () => {
        const { counting } = harness({
            stored: { stockTakeId: 7, items: { '2': '3' }, sentAt: null },
            stockTake: (ApiError) => Promise.reject(new ApiError('network')),
        });

        await counting.load();

        expect(counting.view.status).toBe('offline');
        expect(counting.view.stockTakeId).toBe(7);
        expect(counting.view.items).toEqual({ '2': '3' });
    });

    it('reports a failed load differently from being offline', async () => {
        const { counting } = harness({
            stockTake: (ApiError) =>
                Promise.reject(new ApiError('server', 500)),
        });

        await counting.load();

        expect(counting.view.status).toBe('failed');
    });

    it('keeps the local count when no stock take is open', async () => {
        const { counting } = harness({
            stored: { stockTakeId: 7, items: { '2': '3' }, sentAt: null },
            stockTake: () => Promise.resolve({ stock_take: null }),
        });

        await counting.load();

        expect(counting.view.status).toBe('none');
        expect(counting.view.items).toEqual({ '2': '3' });
    });

    it('does not overwrite an unsent count of another stock take without a warning', async () => {
        const { counting, api, setMeta } = harness({
            stored: { stockTakeId: 6, items: { '2': '3' }, sentAt: null },
            stockTake: () =>
                Promise.resolve({
                    stock_take: stockTake(7, [
                        { product_id: 1, quantity: '9' },
                    ]),
                }),
        });

        await counting.load();

        expect(counting.view.status).toBe('stale');
        expect(counting.view.stockTakeId).toBe(6);
        expect(counting.view.items).toEqual({ '2': '3' });
        expect(counting.view.staleItems).toBe(1);
        expect(setMeta).not.toHaveBeenCalled();

        await counting.send();

        expect(api.submitCounts).not.toHaveBeenCalled();

        await counting.discardStale();

        expect(counting.view.status).toBe('ready');
        expect(counting.view.stockTakeId).toBe(7);
        expect(counting.view.items).toEqual({ '1': '9' });
        expect(setMeta).toHaveBeenCalled();
    });

    it('replaces a stored count that was already sent', async () => {
        const { counting } = harness({
            stored: {
                stockTakeId: 6,
                items: { '2': '3' },
                sentAt: '2026-12-08T10:00:00Z',
            },
        });

        await counting.load();

        expect(counting.view.status).toBe('ready');
        expect(counting.view.stockTakeId).toBe(7);
        expect(counting.view.items).toEqual({});
    });

    it('adds scans of known codes and flags an unknown one', async () => {
        const { counting } = harness({});

        await counting.load();

        expect(counting.scan('111')).toBe(true);
        expect(counting.scan('111')).toBe(true);
        expect(counting.scan('999')).toBe(false);
        expect(counting.view.items).toEqual({ '1': '2' });
        expect(counting.view.unknownCode).toBe('999');
    });

    it('marks the count by the answer to the send', async () => {
        const answers: [NonNullable<Options['submit']>, string, number][] = [
            [
                () =>
                    Promise.resolve({
                        status: 'ok',
                        results: [{ product_id: 1, status: 'counted' }],
                    }),
                'sent',
                0,
            ],
            [
                () =>
                    Promise.resolve({
                        status: 'ok',
                        results: [
                            { product_id: 1, status: 'counted' },
                            { product_id: 2, status: 'unknown_product' },
                        ],
                    }),
                'partial',
                1,
            ],
            [
                () => Promise.resolve({ status: 'not_open', results: [] }),
                'closed',
                0,
            ],
            [
                () => Promise.resolve({ status: 'invalid', results: [] }),
                'invalid',
                0,
            ],
            [
                (ApiError) => Promise.reject(new ApiError('network')),
                'offline',
                0,
            ],
            [
                (ApiError) => Promise.reject(new ApiError('server', 500)),
                'failed',
                0,
            ],
        ];

        for (const [submit, status, failed] of answers) {
            const { counting } = harness({ submit });

            await counting.load();
            counting.scan('111');
            await counting.send();

            expect(counting.view.status, status).toBe(status);
            expect(counting.view.failedItems, status).toBe(failed);
        }
    });
});
