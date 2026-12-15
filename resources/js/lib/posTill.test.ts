import { describe, expect, it, vi } from 'vite-plus/test';
import type { Cart, TillProduct } from './posCart';
import {
    createTillApi,
    readXsrfToken,
    requestQuote,
    sanitizeCode,
    scanBarcode,
} from './posTill';
import type { LookupResult, TillApi } from './posTill';

const cola: TillProduct = {
    sku: 'COLA',
    name: 'Cola',
    unit: null,
    barcode: '5998000000012',
    price: '499',
    price_basis: 'gross',
    price_formatted: '499 Ft',
    vat_rate_code: 'standard',
    stock: '12',
};

const apiReturning = (
    ...results: LookupResult[]
): TillApi & { calls: string[] } => {
    const calls: string[] = [];
    const queue = [...results];

    return {
        calls,
        barcode: async (code) => {
            calls.push(code);

            return queue.shift() ?? { kind: 'unknown' };
        },
    };
};

const response = (status: number, body: unknown = {}) => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => body,
});

describe('scanBarcode', () => {
    it('adds the scanned product to the cart', async () => {
        const api = apiReturning({ kind: 'found', product: cola });

        const outcome = await scanBarcode('5998000000012', [], api, 'standard');

        expect(outcome.kind).toBe('added');
        expect(outcome.kind === 'added' && outcome.cart[0].quantity).toBe('1');
        expect(api.calls).toEqual(['5998000000012']);
    });

    it('raises the quantity on every repeated scan', async () => {
        const api = apiReturning(
            { kind: 'found', product: cola },
            { kind: 'found', product: cola },
            { kind: 'found', product: cola },
        );
        let cart: Cart = [];

        for (let scan = 0; scan < 3; scan++) {
            const outcome = await scanBarcode(
                '5998000000012',
                cart,
                api,
                'standard',
            );

            if (outcome.kind === 'added') {
                cart = outcome.cart;
            }
        }

        expect(cart).toHaveLength(1);
        expect(cart[0].quantity).toBe('3');
    });

    it('reports an unknown barcode and leaves the cart alone', async () => {
        const api = apiReturning({ kind: 'unknown' });

        expect(await scanBarcode('4006381333931', [], api, 'standard')).toEqual(
            {
                kind: 'unknown',
                code: '4006381333931',
            },
        );
    });

    it.each(['inactive', 'rate_limited', 'failed'] as const)(
        'passes the %s outcome through with the scanned code',
        async (kind) => {
            const outcome = await scanBarcode(
                '123456',
                [],
                apiReturning({ kind } as LookupResult),
                'standard',
            );

            expect(outcome).toEqual({ kind, code: '123456' });
        },
    );

    it('ignores an empty or whitespace-only scan without calling the server', async () => {
        const api = apiReturning();

        expect(await scanBarcode('  \r\n', [], api, 'standard')).toEqual({
            kind: 'ignored',
        });
        expect(api.calls).toEqual([]);
    });

    it('strips control characters and caps the length', () => {
        expect(sanitizeCode(' 5998\u0000000\u0007012\r\n')).toBe('5998000012');
        expect(sanitizeCode('9'.repeat(100))).toHaveLength(64);
    });
});

describe('createTillApi', () => {
    const urls = {
        barcode: '/app/pos/products/barcode',
        search: '/app/pos/products/search',
    };

    it('sends the code and the location and maps the product', async () => {
        const fetcher = vi.fn(async () => response(200, { product: cola }));
        const api = createTillApi(fetcher, urls, () => 7);

        expect(await api.barcode('5998000000012')).toEqual({
            kind: 'found',
            product: cola,
        });
        expect(fetcher).toHaveBeenCalledWith(
            '/app/pos/products/barcode?code=5998000000012&location_id=7',
            expect.objectContaining({ credentials: 'same-origin' }),
        );
    });

    it.each([
        [404, {}, 'unknown'],
        [422, { code: 'inactive' }, 'inactive'],
        [422, { errors: {} }, 'failed'],
        [429, {}, 'rate_limited'],
        [500, {}, 'failed'],
    ] as const)('maps status %i to %s', async (status, body, kind) => {
        const api = createTillApi(
            async () => response(status, body),
            urls,
            () => 1,
        );

        expect((await api.barcode('1234')).kind).toBe(kind);
    });

    it('fails without a location or on a network error', async () => {
        const noLocation = createTillApi(
            async () => response(200),
            urls,
            () => null,
        );
        const offline = createTillApi(
            async () => {
                throw new TypeError('network');
            },
            urls,
            () => 1,
        );

        expect((await noLocation.barcode('1234')).kind).toBe('failed');
        expect((await offline.barcode('1234')).kind).toBe('failed');
    });

    it('returns the search results or null when the search fails', async () => {
        const ok = createTillApi(
            async () => response(200, { products: [cola] }),
            urls,
            () => 1,
        );
        const failing = createTillApi(
            async () => response(429),
            urls,
            () => 1,
        );

        expect(await ok.search('col')).toEqual([cola]);
        expect(await failing.search('col')).toBeNull();
    });
});

describe('quote request', () => {
    it('reads the xsrf token from the cookie string', () => {
        expect(readXsrfToken('a=1; XSRF-TOKEN=abc%3D%3D; b=2')).toBe('abc==');
        expect(readXsrfToken('a=1')).toBeNull();
    });

    it('posts the cart as json with the xsrf header and returns the quote', async () => {
        const fetcher = vi.fn(async () =>
            response(200, { gross_total_formatted: '499 Ft' }),
        );

        const quote = await requestQuote(
            fetcher,
            '/app/pos/quote',
            { payment_method: 'card', cash_received: null, lines: [] },
            'token',
        );

        expect(quote).toMatchObject({ gross_total_formatted: '499 Ft' });

        const [, init] = fetcher.mock.calls[0] as unknown as [
            string,
            RequestInit,
        ];

        expect(init.method).toBe('POST');
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe(
            'token',
        );
    });

    it('returns null when the server refuses the quote', async () => {
        expect(
            await requestQuote(
                async () => response(422),
                '/app/pos/quote',
                { payment_method: 'card', cash_received: null, lines: [] },
                null,
            ),
        ).toBeNull();
    });
});
